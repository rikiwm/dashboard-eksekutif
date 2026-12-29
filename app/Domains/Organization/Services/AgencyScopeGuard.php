<?php

declare(strict_types=1);

namespace App\Domains\Organization\Services;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;

final class AgencyScopeGuard
{
    /**
     * @var array<int, string>
     */
    private const array CROSS_AGENCY_ROLES = [
        'developer',
        'wali_kota',
        'sekda',
        'admin_bappeda',
        'tim_khusus',
        'admin_diskominfo',
    ];

    public function canAccessAgency(User $user, ?string $agencyId): bool
    {
        if ($user->hasAnyRole(self::CROSS_AGENCY_ROLES)) {
            return true;
        }

        if ($agencyId === null || $user->agency_id === null) {
            return false;
        }

        return $user->agency_id === $agencyId;
    }

    /**
     * @param  array<int, ?string>  $agencyIds
     */
    public function canAccessAnyAgency(User $user, array $agencyIds): bool
    {
        if ($user->hasAnyRole(self::CROSS_AGENCY_ROLES)) {
            return true;
        }

        if ($user->agency_id === null) {
            return false;
        }

        return in_array($user->agency_id, array_filter($agencyIds), true);
    }

    public function assertCanAccessAgency(
        User $user,
        ?string $agencyId,
        string $message = 'Anda tidak memiliki akses untuk mengubah data milik OPD lain.',
    ): void {
        if ($this->canAccessAgency($user, $agencyId)) {
            return;
        }

        $this->throwForbidden($message);
    }

    /**
     * @param  array<int, ?string>  $agencyIds
     */
    public function assertCanAccessAnyAgency(
        User $user,
        array $agencyIds,
        string $message = 'Anda tidak memiliki akses untuk mengubah data milik OPD lain.',
    ): void {
        if ($this->canAccessAnyAgency($user, $agencyIds)) {
            return;
        }

        $this->throwForbidden($message);
    }

    private function throwForbidden(string $message): never
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'error' => [
                'code' => 'FORBIDDEN_OPD_SCOPE',
                'message' => $message,
                'details' => [],
            ],
        ], 403));
    }
}
