<?php

namespace Modules\Administrator\Repositories;

use Modules\Administrator\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class RoleRepository
{
    protected $model;
    protected $permissionModel;

    public function __construct(Role $model, Permission $permissionModel)
    {
        $this->model = $model;
        $this->permissionModel = $permissionModel;
    }

    /**
     * Get all roles
     */
    public function all(): Collection
    {
        return $this->model->with('permissions')->get();
    }

    /**
     * Get roles with pagination
     */
    public function paginate(int $perPage, int $companyId): LengthAwarePaginator
    {
        return $this->model->query()
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->with('permissions')
            ->withCount([
                'users' => function ($query) {
                    $query->where('users.del_status', 'Live');
                },
            ])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Find role by ID
     */
    public function find(int $id): ?Role
    {
        return $this->model->find($id);
    }

    /**
     * Find role by ID with relationships
     */
    public function findWithRelations(int $id): ?Role
    {
        return $this->model->with('permissions')->find($id);
    }

    /**
     * Create a new role
     */
    public function create(array $data): Role
    {
        return $this->model->create($data);
    }

    /**
     * Update a role
     */
    public function update(Role $role, array $data): bool
    {
        return $role->update($data);
    }

    /**
     * Delete a role
     */
    public function delete(Role $role): bool
    {
        return $role->delete();
    }

    /**
     * Find role by encrypted ID
     */
    public function findByEncryptedId(string $encryptedId): ?Role
    {
        try {
            $id = decrypt($encryptedId);
            // Ensure the decrypted value is an integer
            $id = (int) $id;
            \Log::info('Attempting to find role with encrypted ID: ' . $encryptedId . ', decrypted ID: ' . $id);
            return $this->findWithRelations($id);
        } catch (\Exception $e) {
            \Log::error('Error decrypting encrypted ID: ' . $encryptedId . ', error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get all permissions grouped by group_name
     */
    public function getAllPermissionsGrouped(): Collection
    {
        return $this->getAllPermissions()->groupBy('group_name');
    }

    /**
     * Get all permissions
     */
    public function getAllPermissions(): Collection
    {
        $query = $this->permissionModel->newQuery();
        \App\Support\DisabledPosPermissions::enabledQuery($query);
        return $query->get();
    }

    /**
     * Get permissions by IDs
     */
    public function getPermissionsByIds(array $ids): Collection
    {
        $query = $this->permissionModel->whereIn('id', $ids);
        \App\Support\DisabledPosPermissions::enabledQuery($query);
        return $query->get();
    }

    /**
     * Sync permissions to a role
     */
    public function syncPermissions(Role $role, array $permissionIds): Role
    {
        // Get permission names from IDs
        $permissions = $this->getPermissionsByIds($permissionIds)->pluck('name');
        $preserved = $role->permissions->filter([\App\Support\DisabledPosPermissions::class, 'includes'])->pluck('name');
        return $role->syncPermissions($permissions->merge($preserved)->unique()->values()->all());
    }

    /**
     * Search roles by name
     */
    public function searchByName(string $name, int $companyId): Collection
    {
        return $this->model->query()
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->where('name', 'like', "%{$name}%")
            ->with('permissions')
            ->withCount([
                'users' => function ($query) {
                    $query->where('users.del_status', 'Live');
                },
            ])
            ->orderBy('name')
            ->get();
    }

    /**
     * Get role count
     */
    public function getCountForCompany(int $companyId): int
    {
        return $this->model->query()
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->count();
    }

    /**
     * Get permission count
     */
    public function getPermissionCount(): int
    {
        return $this->getAllPermissions()->count();
    }

    /**
     * Check if role name exists
     */
    public function nameExists(string $name, int $companyId, ?int $excludeId = null): bool
    {
        $query = $this->model->query()
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->where('name', $name);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }
}
