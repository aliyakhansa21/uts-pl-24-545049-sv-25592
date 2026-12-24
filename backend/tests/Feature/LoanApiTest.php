<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanApiTest extends TestCase
{
    use RefreshDatabase;

    private function createItem(string $name = 'Laptop ThinkPad', int $quantity = 10, string $location = 'Gudang A'): Item
    {
        return Item::create([
            'name' => $name,
            'quantity' => $quantity,
            'location' => $location,
        ]);
    }

    public function test_unauthorized_access_to_loan_endpoints_returns_401(): void
    {
        $owner = User::factory()->create();
        $item = $this->createItem(quantity: 10);
        $loan = Loan::create([
            'user_id' => $owner->id,
            'item_id' => $item->id,
            'quantity' => 2,
            'returned_at' => null,
        ]);

        $this->getJson('/api/loans')->assertStatus(401);

        $this->postJson('/api/loans', [
            'item_id' => $item->id,
            'quantity' => 1,
        ])->assertStatus(401);

        $this->postJson("/api/loans/{$loan->id}/return")->assertStatus(401);

        $this->assertDatabaseCount('loans', 1);
        $this->assertSame(10, $item->fresh()->quantity);
    }

    public function test_can_create_loan_and_atomically_decrease_item_stock(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem(quantity: 10);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/loans', [
            'item_id' => $item->id,
            'quantity' => 3,
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'id',
                'user_id',
                'item_id',
                'quantity',
                'returned_at',
                'item' => ['id', 'name', 'quantity', 'location'],
            ])
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('item_id', $item->id)
            ->assertJsonPath('quantity', 3)
            ->assertJsonPath('returned_at', null)
            ->assertJsonPath('item.quantity', 7);

        $this->assertDatabaseHas('loans', [
            'user_id' => $user->id,
            'item_id' => $item->id,
            'quantity' => 3,
            'returned_at' => null,
        ]);
        $this->assertSame(7, $item->fresh()->quantity);
    }

    public function test_cannot_have_more_than_two_active_loans(): void
    {
        $user = User::factory()->create();
        $item1 = $this->createItem('Proyektor Epson', 5, 'Gudang A');
        $item2 = $this->createItem('Router Mikrotik', 5, 'Gudang B');
        $item3 = $this->createItem('Switch Cisco', 10, 'Gudang C');

        Loan::create([
            'user_id' => $user->id,
            'item_id' => $item1->id,
            'quantity' => 1,
            'returned_at' => null,
        ]);
        Loan::create([
            'user_id' => $user->id,
            'item_id' => $item2->id,
            'quantity' => 1,
            'returned_at' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/loans', [
            'item_id' => $item3->id,
            'quantity' => 1,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['item_id']);

        $this->assertDatabaseCount('loans', 2);
        $this->assertSame(10, $item3->fresh()->quantity);
    }

    public function test_cannot_create_duplicate_active_loan_for_same_item(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem(quantity: 8);

        Loan::create([
            'user_id' => $user->id,
            'item_id' => $item->id,
            'quantity' => 2,
            'returned_at' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/loans', [
            'item_id' => $item->id,
            'quantity' => 1,
        ]);

        $response->assertStatus(409);

        $this->assertDatabaseCount('loans', 1);
        $this->assertSame(8, $item->fresh()->quantity);
    }

    public function test_cannot_borrow_when_quantity_exceeds_stock(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem(quantity: 2);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/loans', [
            'item_id' => $item->id,
            'quantity' => 3,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        $this->assertDatabaseCount('loans', 0);
        $this->assertSame(2, $item->fresh()->quantity);
    }

    public function test_cannot_borrow_when_quantity_is_less_than_one(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem(quantity: 5);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/loans', [
            'item_id' => $item->id,
            'quantity' => 0,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        $this->assertDatabaseCount('loans', 0);
        $this->assertSame(5, $item->fresh()->quantity);
    }

    public function test_get_loans_returns_only_active_loans_for_authenticated_user_ordered_by_latest_id(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $item1 = $this->createItem('Monitor Dell', 5, 'Gudang A');
        $item2 = $this->createItem('Keyboard Logitech', 5, 'Gudang B');
        $item3 = $this->createItem('Mouse Wireless', 5, 'Gudang C');

        $olderActiveLoan = Loan::create([
            'user_id' => $user->id,
            'item_id' => $item1->id,
            'quantity' => 1,
            'returned_at' => null,
        ]);
        Loan::create([
            'user_id' => $user->id,
            'item_id' => $item2->id,
            'quantity' => 1,
            'returned_at' => now(),
        ]);
        $newerActiveLoan = Loan::create([
            'user_id' => $user->id,
            'item_id' => $item3->id,
            'quantity' => 2,
            'returned_at' => null,
        ]);
        Loan::create([
            'user_id' => $otherUser->id,
            'item_id' => $item1->id,
            'quantity' => 1,
            'returned_at' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/loans');

        $response->assertStatus(200)
            ->assertJsonCount(2)
            ->assertJsonStructure([
                '*' => [
                    'id',
                    'user_id',
                    'item_id',
                    'quantity',
                    'returned_at',
                    'item' => ['id', 'name', 'quantity', 'location'],
                ],
            ]);

        $ids = array_column($response->json(), 'id');
        $this->assertSame([$newerActiveLoan->id, $olderActiveLoan->id], $ids);
    }

    public function test_can_return_active_loan_and_restore_item_stock(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem(quantity: 7);
        $loan = Loan::create([
            'user_id' => $user->id,
            'item_id' => $item->id,
            'quantity' => 3,
            'returned_at' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson("/api/loans/{$loan->id}/return");

        $response->assertStatus(200)
            ->assertJsonPath('item.quantity', 10);

        $this->assertNotNull($response->json('returned_at'));
        $this->assertNotNull($loan->fresh()->returned_at);
        $this->assertSame(10, $item->fresh()->quantity);
    }

    public function test_cannot_return_already_returned_loan_returns_409(): void
    {
        $user = User::factory()->create();
        $item = $this->createItem(quantity: 10);
        $loan = Loan::create([
            'user_id' => $user->id,
            'item_id' => $item->id,
            'quantity' => 3,
            'returned_at' => now(),
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson("/api/loans/{$loan->id}/return");

        $response->assertStatus(409);
        $this->assertSame(10, $item->fresh()->quantity);
    }

    public function test_cannot_return_another_users_loan_returns_403(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $item = $this->createItem(quantity: 8);
        $loan = Loan::create([
            'user_id' => $owner->id,
            'item_id' => $item->id,
            'quantity' => 2,
            'returned_at' => null,
        ]);

        $response = $this->actingAs($otherUser, 'sanctum')->postJson("/api/loans/{$loan->id}/return");

        $response->assertStatus(403);
        $this->assertNull($loan->fresh()->returned_at);
        $this->assertSame(8, $item->fresh()->quantity);
    }

    public function test_return_nonexistent_loan_returns_404(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/loans/999999/return');

        $response->assertStatus(404);
    }
}
