<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminPermissions;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Superadmin management of admin and editor user accounts with per-module permissions.
 */
class UserController extends Controller
{
    public function index(): Response
    {
        AdminPermissions::ensureExist();

        $users = User::query()
            ->with(['roles:id,name', 'permissions:id,name'])
            ->orderBy('name')
            ->get()
            ->map(function (User $user) {
                $role = $user->roles->first()?->name ?? 'editor';

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'role' => $role,
                    'permissions' => $role === 'superadmin'
                        ? AdminPermissions::keys()
                        : $user->permissions->pluck('name')->values()->all(),
                    'created_at' => $user->created_at?->format('d M Y'),
                ];
            });

        return Inertia::render('admin/Users', [
            'users' => $users,
            'availablePermissions' => AdminPermissions::labels(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        AdminPermissions::ensureExist();

        $validated = $request->validate(
            [
                'name' => ['required', 'string', 'max:100'],
                'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
                'role' => ['required', Rule::in(['superadmin', 'editor'])],
                'permissions' => ['required_if:role,editor', 'array'],
                'permissions.*' => ['string', Rule::in(AdminPermissions::keys())],
                'is_active' => ['boolean'],
            ],
            array_merge(ValidationRules::messages(), [
                'permissions.required_if' => 'Pilih minimal 1 menu yang boleh diakses oleh Editor.',
            ]),
            array_merge(ValidationRules::attributes(), [
                'permissions' => 'akses menu',
            ]),
        );

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $user->syncRoles([$validated['role']]);
        $user->syncPermissions($validated['role'] === 'superadmin' ? [] : ($validated['permissions'] ?? []));

        return back()->with('success', 'Akun pengguna baru berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        AdminPermissions::ensureExist();

        $validated = $request->validate(
            [
                'name' => ['required', 'string', 'max:100'],
                'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
                'password' => ['nullable', 'string', 'min:8', 'confirmed'],
                'role' => ['required', Rule::in(['superadmin', 'editor'])],
                'permissions' => ['required_if:role,editor', 'array'],
                'permissions.*' => ['string', Rule::in(AdminPermissions::keys())],
                'is_active' => ['required', 'boolean'],
            ],
            array_merge(ValidationRules::messages(), [
                'permissions.required_if' => 'Pilih minimal 1 menu yang boleh diakses oleh Editor.',
            ]),
            array_merge(ValidationRules::attributes(), [
                'permissions' => 'akses menu',
            ]),
        );

        if ($request->user()->id === $user->id) {
            if (! $validated['is_active']) {
                return back()->withErrors(['is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
            }
            if ($validated['role'] !== 'superadmin') {
                return back()->withErrors(['role' => 'Anda tidak dapat menurunkan peran akun Anda sendiri.']);
            }
        }

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'is_active' => (bool) $validated['is_active'],
        ]);

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();
        $user->syncRoles([$validated['role']]);
        $user->syncPermissions($validated['role'] === 'superadmin' ? [] : ($validated['permissions'] ?? []));

        return back()->with('success', 'Data pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $user->delete();

        return back()->with('success', 'Akun pengguna berhasil dihapus.');
    }
}
