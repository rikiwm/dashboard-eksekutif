<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Organization\Models\Agency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule as ValidationRule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class RoleManagementController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const array SYSTEM_ROLES = [
        'developer',
        'wali_kota',
        'sekda',
        'admin_bappeda',
        'operator_opd',
        'kepala_opd',
        'tim_khusus',
        'admin_diskominfo',
    ];

    /**
     * @var array<string, string>
     */
    private const array GROUP_LABELS = [
        'dashboard' => 'Dashboard Eksekutif',
        'progul' => 'Monitoring Progul',
        'target' => 'Target & Revisi Baseline',
        'achievement' => 'Capaian Indikator',
        'evidence' => 'Eviden & Desk Review',
        'verification' => 'Verifikasi Lapangan (Tim Khusus)',
        'agency_performance' => 'Kinerja OPD & Layanan',
        'gis' => 'GIS / Peta Strategis',
        'issue' => 'Isu & Pengaduan Publik',
        'policy' => 'Arahan & Kebijakan',
        'organization' => 'Organisasi & Jabatan',
        'rule' => 'Analisis & Rule Engine',
        'finding' => 'Temuan & Tindak Lanjut',
        'ingest' => 'Integrasi Data & Audit',
        'users' => 'Manajemen Pengguna',
        'roles' => 'Manajemen Role & Akses',
    ];

    public function index(Request $request): JsonResponse
    {
        $this->authorizeManagement($request);

        $userCountsByRole = DB::table('model_has_roles')
            ->selectRaw('role_id, COUNT(*) as total')
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name')
            ->orderByRaw("CASE WHEN name = 'developer' THEN 0 ELSE 1 END, name ASC")
            ->get()
            ->map(static fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
                'users_count' => (int) ($userCountsByRole[$role->id] ?? 0),
                'is_system' => in_array($role->name, self::SYSTEM_ROLES, true),
                'is_full_access' => $role->name === 'developer',
            ])
            ->values();

        $allPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->pluck('name');

        $groupedPermissions = $allPermissions
            ->groupBy(static fn (string $perm): string => explode('.', $perm)[0] ?? 'other')
            ->map(static fn ($perms, string $group): array => [
                'group' => $group,
                'label' => self::GROUP_LABELS[$group] ?? ucfirst(str_replace('_', ' ', $group)),
                'permissions' => $perms->values()->all(),
            ])
            ->values();

        $users = User::query()
            ->with(['agency:id,short_name,name', 'roles:id,name'])
            ->orderBy('name')
            ->get()
            ->map(static fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'agency_id' => $user->agency_id,
                'agency' => $user->agency ? [
                    'id' => $user->agency->id,
                    'short_name' => $user->agency->short_name,
                    'name' => $user->agency->name,
                ] : null,
                'roles' => $user->roles->pluck('name')->values()->all(),
            ])
            ->values();

        $agencies = Agency::query()
            ->select(['id', 'short_name', 'name'])
            ->orderBy('short_name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'roles' => $roles,
                'permission_groups' => $groupedPermissions,
                'all_permissions' => $allPermissions->values()->all(),
                'users' => $users,
                'agencies' => $agencies,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeManagement($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', 'unique:roles,name'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        $role = Role::create([
            'name' => $data['name'],
            'guard_name' => 'web',
        ]);
        $role->syncPermissions($data['permissions'] ?? []);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        activity('rbac')
            ->causedBy($request->user())
            ->withProperties([
                'role' => $role->name,
                'permissions_count' => count($data['permissions'] ?? []),
            ])
            ->log("Menambahkan role baru '{$role->name}'");

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions()->pluck('name')->sort()->values()->all(),
                'users_count' => 0,
                'is_system' => false,
                'is_full_access' => false,
            ],
        ], 201);
    }

    public function update(Request $request, int $roleId): JsonResponse
    {
        $this->authorizeManagement($request);

        $role = Role::query()->where('guard_name', 'web')->findOrFail($roleId);

        if ($role->name === 'developer') {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'ROLE_PROTECTED',
                    'message' => 'Role developer selalu memiliki akses penuh (Full Access) dan tidak dapat dikurangi.',
                    'details' => [],
                ],
            ], 422);
        }

        $isSystem = in_array($role->name, self::SYSTEM_ROLES, true);

        $data = $request->validate([
            'name' => [
                'sometimes',
                'string',
                'max:64',
                'regex:/^[a-z0-9_]+$/',
                ValidationRule::unique('roles', 'name')->ignore($role->id),
            ],
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        if (! $isSystem && isset($data['name']) && $data['name'] !== $role->name) {
            $role->update(['name' => $data['name']]);
        }

        $role->syncPermissions($data['permissions']);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        activity('rbac')
            ->causedBy($request->user())
            ->withProperties([
                'role' => $role->name,
                'permissions_count' => count($data['permissions']),
            ])
            ->log("Memperbarui matriks izin role '{$role->name}'");

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions()->pluck('name')->sort()->values()->all(),
                'users_count' => (int) DB::table('model_has_roles')->where('role_id', $role->id)->count(),
                'is_system' => $isSystem,
                'is_full_access' => false,
            ],
        ]);
    }

    public function destroy(Request $request, int $roleId): JsonResponse
    {
        $this->authorizeManagement($request);

        $role = Role::query()->where('guard_name', 'web')->findOrFail($roleId);

        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'ROLE_PROTECTED',
                    'message' => "Role sistem '{$role->name}' tidak dapat dihapus.",
                    'details' => [],
                ],
            ], 422);
        }

        if (DB::table('model_has_roles')->where('role_id', $role->id)->exists()) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'ROLE_IN_USE',
                    'message' => "Role '{$role->name}' masih digunakan oleh pengguna. Pindahkan pengguna terlebih dahulu.",
                    'details' => [],
                ],
            ], 422);
        }

        $roleName = $role->name;
        $role->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        activity('rbac')
            ->causedBy($request->user())
            ->withProperties(['role' => $roleName])
            ->log("Menghapus role '{$roleName}'");

        return response()->json([
            'success' => true,
            'data' => ['deleted' => true, 'name' => $roleName],
        ]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        $this->authorizeManagement($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'max:100'],
            'agency_id' => ['nullable', 'uuid', 'exists:agencies,id'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,name'],
        ]);

        if (in_array('developer', $data['roles'], true) && ! $request->user()->hasRole('developer')) {
            abort(403, 'Hanya akun developer yang dapat menugaskan role developer.');
        }

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'agency_id' => $data['agency_id'] ?? null,
        ]);
        $user->syncRoles($data['roles']);

        activity('rbac')
            ->performedOn($user)
            ->causedBy($request->user())
            ->withProperties(['roles' => $data['roles'], 'agency_id' => $user->agency_id])
            ->log("Membuat pengguna baru '{$user->email}'");

        $user->load(['agency:id,short_name,name', 'roles:id,name']);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'agency_id' => $user->agency_id,
                'agency' => $user->agency,
                'roles' => $user->roles->pluck('name')->values()->all(),
            ],
        ], 201);
    }

    public function updateUserRole(Request $request, User $user): JsonResponse
    {
        $this->authorizeManagement($request);

        $data = $request->validate([
            'agency_id' => ['nullable', 'uuid', 'exists:agencies,id'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,name'],
        ]);

        $assigningDeveloper = in_array('developer', $data['roles'], true);
        $wasDeveloper = $user->hasRole('developer');

        if (($assigningDeveloper || $wasDeveloper) && ! $request->user()->hasRole('developer')) {
            abort(403, 'Hanya akun developer yang dapat mengubah penugasan role developer.');
        }

        $user->update([
            'agency_id' => $data['agency_id'] ?? null,
        ]);
        $user->syncRoles($data['roles']);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        activity('rbac')
            ->performedOn($user)
            ->causedBy($request->user())
            ->withProperties(['roles' => $data['roles'], 'agency_id' => $user->agency_id])
            ->log("Memperbarui role & OPD untuk '{$user->email}'");

        $user->load(['agency:id,short_name,name', 'roles:id,name']);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'agency_id' => $user->agency_id,
                'agency' => $user->agency,
                'roles' => $user->roles->pluck('name')->values()->all(),
            ],
        ]);
    }

    private function authorizeManagement(Request $request): void
    {
        $user = $request->user();
        if ($user === null || (! $user->can('roles.manage') && ! $user->can('users.manage'))) {
            abort(403, 'Anda tidak memiliki izin mengelola role dan akses.');
        }
    }
}
