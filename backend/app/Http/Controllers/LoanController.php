<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class LoanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $loans = Loan::with('item:id,name,quantity,location')
            ->where('user_id', $request->user()->id)
            ->whereNull('returned_at')
            ->latest('id')
            ->get();

        return response()->json($loans, 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'item_id' => 'required|integer|exists:items,id',
            'quantity' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();
        $userId = (int) $request->user()->id;
        $itemId = (int) $validated['item_id'];
        $quantity = (int) $validated['quantity'];

        return DB::transaction(function () use ($userId, $itemId, $quantity): JsonResponse {
            // Kunci baris user terlebih dahulu untuk mencegah race condition batas 2 pinjaman aktif
            User::whereKey($userId)->lockForUpdate()->firstOrFail();

            // Kunci baris item untuk mencegah race condition stok minus
            $item = Item::whereKey($itemId)->lockForUpdate()->firstOrFail();

            // a. Cek duplikat pinjaman aktif (409)
            $hasActiveLoan = Loan::where('user_id', $userId)
                ->where('item_id', $item->id)
                ->whereNull('returned_at')
                ->exists();

            if ($hasActiveLoan) {
                return response()->json([
                    'message' => 'Anda masih memiliki peminjaman aktif untuk barang ini.',
                ], 409);
            }

            // b. Cek batas maksimal 2 pinjaman aktif (422)
            $activeLoanCount = Loan::where('user_id', $userId)
                ->whereNull('returned_at')
                ->count();

            if ($activeLoanCount >= 2) {
                return response()->json([
                    'message' => 'Maksimal 2 peminjaman aktif per pengguna.',
                    'errors' => [
                        'item_id' => ['Anda sudah memiliki 2 peminjaman aktif.'],
                    ],
                ], 422);
            }

            // c. Cek kecukupan stok (422)
            if ($item->quantity < $quantity) {
                return response()->json([
                    'message' => 'Stok barang tidak mencukupi.',
                    'errors' => [
                        'quantity' => ["Jumlah pinjam melebihi stok tersedia ({$item->quantity})."],
                    ],
                ], 422);
            }

            $item->quantity -= $quantity;
            $item->save();

            $loan = Loan::create([
                'user_id' => $userId,
                'item_id' => $item->id,
                'quantity' => $quantity,
                'returned_at' => null,
            ]);

            $loan->load('item:id,name,quantity,location');

            return response()->json($loan, 201);
        });
    }

    public function returnLoan(Request $request, Loan $loan): JsonResponse
    {
        // Cek kepemilikan terlebih dahulu agar user lain tidak bisa menebak status pinjaman
        if ($loan->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'Anda tidak memiliki izin untuk mengembalikan peminjaman ini.',
            ], 403);
        }

        return DB::transaction(function () use ($loan): JsonResponse {
            $lockedLoan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($lockedLoan->returned_at !== null) {
                return response()->json([
                    'message' => 'Peminjaman ini sudah dikembalikan sebelumnya.',
                ], 409);
            }

            $item = Item::whereKey($lockedLoan->item_id)->lockForUpdate()->firstOrFail();

            $lockedLoan->returned_at = now();
            $lockedLoan->save();

            $item->quantity += $lockedLoan->quantity;
            $item->save();

            $lockedLoan->load('item:id,name,quantity,location');

            return response()->json($lockedLoan, 200);
        });
    }
}
