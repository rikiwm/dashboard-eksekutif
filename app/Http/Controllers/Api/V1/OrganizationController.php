<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Models\Official;
use App\Domains\Organization\Models\Position;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrganizationController extends Controller
{
    public function index(): JsonResponse
    {
        $agencies = Agency::query()
            ->with([
                'positions.activeOfficial',
                'units:id,agency_id,code,name,type,address,is_blud',
            ])
            ->withCount(['flagshipPrograms', 'positions', 'units'])
            ->orderBy('name')
            ->get();

        return response()->json(['success' => true, 'data' => $agencies]);
    }

    public function storePosition(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agency_id' => ['required', 'uuid', 'exists:agencies,id'],
            'code' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            'echelon' => ['nullable', 'string', 'max:20'],
            'is_vacant' => ['boolean'],
            'is_acting_plt' => ['boolean'],
            'acting_since' => ['nullable', 'date'],
        ]);

        $position = Position::query()->create($data);

        return response()->json(['success' => true, 'data' => $position->load('activeOfficial')], 201);
    }

    public function assignOfficial(Request $request, Position $position): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nip' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_acting_plt' => ['boolean'],
            'appointed_at' => ['nullable', 'date'],
        ]);

        $official = DB::transaction(function () use ($position, $data): Official {
            Official::query()
                ->where('position_id', $position->id)
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'ended_at' => now()->toDateString(),
                ]);

            $isPlt = (bool) ($data['is_acting_plt'] ?? false);
            $appointedAt = $data['appointed_at'] ?? now()->toDateString();

            $newOfficial = Official::query()->updateOrCreate(
                ['nip' => $data['nip'] ?? ('NIP-' . substr($position->id, 0, 8) . '-' . time())],
                [
                    'agency_id' => $position->agency_id,
                    'position_id' => $position->id,
                    'name' => $data['name'],
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'is_active' => true,
                    'appointed_at' => $appointedAt,
                    'ended_at' => null,
                ]
            );

            $position->update([
                'is_vacant' => false,
                'is_acting_plt' => $isPlt,
                'acting_since' => $isPlt ? $appointedAt : null,
            ]);

            return $newOfficial;
        });

        return response()->json([
            'success' => true,
            'data' => [
                'position' => $position->fresh('activeOfficial'),
                'official' => $official,
            ],
        ]);
    }
}
