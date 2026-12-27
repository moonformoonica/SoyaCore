<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Requests\ResetPasswordUserRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\LaporanTransaksi;
use App\Models\Pembatalan;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Manajemen akun kasir oleh manager. Akun yang sudah punya riwayat hanya boleh dinonaktifkan. */
class UserController extends Controller
{
    public function index(): JsonResponse
    {
        $users = User::query()
            ->orderBy('role')      // manager dulu, baru kasir
            ->orderBy('nama')
            ->get()
            ->map(fn (User $u) => $this->profil($u) + [
                'bisa_dihapus' => ! $this->punyaRiwayat($u),
            ]);

        return response()->json(['data' => $users]);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $data['is_active'] ??= true; // default DB tidak ter-hydrate di instance hasil create()

        $user = User::create($data); // password di-hash oleh cast 'hashed'

        return response()->json(['user' => $this->profil($user)], 201);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($request, $user, $data) {
            $this->kunciManajemenManager();

            $user = User::query()->lockForUpdate()->findOrFail($user->getKey());

            $this->pastikanBukanMenguncidiriSendiri($request, $user, $data);
            $this->pastikanMasihAdaManagerAktif($user, $data);

            $user->update($data);

            // Sanctum tidak cek `is_active` tiap request; cabut semua token saat dinonaktifkan.
            if (array_key_exists('is_active', $data) && ! $data['is_active']) {
                $user->tokens()->delete();
            }

            return $user;
        });

        return response()->json(['user' => $this->profil($user)]);
    }

    public function resetPassword(ResetPasswordUserRequest $request, User $user): JsonResponse
    {
        $user->update(['password' => $request->validated()['password_baru']]);

        $user->tokens()->delete();

        return response()->json([
            'message' => "Password {$user->nama} berhasil direset. Semua perangkat yang masih login sudah dikeluarkan.",
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $nama = DB::transaction(function () use ($request, $user) {
            $this->kunciManajemenManager();

            $user = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($request->user()->id === $user->id) {
                throw new ApiException(
                    'tidak_bisa_hapus_diri_sendiri',
                    'Akun sendiri tidak bisa dihapus. Minta manager lain yang melakukannya.',
                    422,
                );
            }

            $this->pastikanMasihAdaManagerAktif($user, ['is_active' => false]);

            if ($this->punyaRiwayat($user)) {
                throw new ApiException(
                    'akun_punya_riwayat',
                    "{$user->nama} sudah pernah tercatat di transaksi atau laporan, jadi tidak bisa dihapus. "
                        .'Nonaktifkan saja: akunnya tidak bisa login lagi, tapi riwayat penjualannya tetap utuh di laporan.',
                    422,
                );
            }

            $nama = $user->nama;

            $user->tokens()->delete();
            $user->delete();

            return $nama;
        });

        return response()->json(['message' => "Akun {$nama} dihapus permanen."]);
    }

    private function punyaRiwayat(User $user): bool
    {
        return Transaksi::where('dibayar_oleh', $user->id)->exists()
            || Transaksi::where('user_id', $user->id)->exists()
            || Pembatalan::where('user_id', $user->id)->exists()
            || LaporanTransaksi::where('kasir_user_id', $user->id)->exists();
    }

    /** @param  array<string, mixed>  $data */
    private function pastikanBukanMenguncidiriSendiri(Request $request, User $user, array $data): void
    {
        if ($request->user()->id !== $user->id) {
            return;
        }

        if (array_key_exists('is_active', $data) && ! $data['is_active']) {
            throw new ApiException(
                'tidak_bisa_nonaktifkan_diri_sendiri',
                'Akun sendiri tidak bisa dinonaktifkan. Minta manager lain yang melakukannya.',
                422,
            );
        }

        if (array_key_exists('role', $data) && $data['role'] !== $user->role) {
            throw new ApiException(
                'tidak_bisa_ubah_role_sendiri',
                'Role akun sendiri tidak bisa diubah. Minta manager lain yang melakukannya.',
                422,
            );
        }
    }

    // Serialisasi perubahan role/status manager di PostgreSQL.
    private function kunciManajemenManager(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(?)', [crc32('manager_aktif')]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function pastikanMasihAdaManagerAktif(User $user, array $data): void
    {
        if ($user->role !== 'manager' || ! $user->is_active) {
            return;
        }

        $turunRole = array_key_exists('role', $data) && $data['role'] !== 'manager';
        $dinonaktifkan = array_key_exists('is_active', $data) && ! $data['is_active'];

        if (! $turunRole && ! $dinonaktifkan) {
            return;
        }

        $managerAktifLain = User::query()
            ->where('role', 'manager')
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->lockForUpdate()
            ->exists();

        if (! $managerAktifLain) {
            throw new ApiException(
                'manager_terakhir',
                'Ini satu-satunya manager aktif yang tersisa. Angkat manager lain dulu sebelum mengubah akun ini.',
                422,
            );
        }
    }

    /** @return array<string, mixed> */
    private function profil(User $user): array
    {
        return [
            'id' => $user->id,
            'nama' => $user->nama,
            'email' => $user->email,
            'no_telepon' => $user->no_telepon,
            'role' => $user->role,
            'is_active' => $user->is_active,
        ];
    }
}
