<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Policy\Models\PolicyDocument;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PolicyController extends Controller
{
    public function index(): JsonResponse
    {
        $policies = PolicyDocument::query()
            ->with(['flagshipPrograms:id,code,name', 'media'])
            ->orderByDesc('issued_date')
            ->get()
            ->map(function (PolicyDocument $pol): array {
                return array_merge($pol->toArray(), [
                    'media_url' => $pol->getFirstMediaUrl('policy_file') ?: null,
                    'is_expired' => $pol->status !== 'active'
                        || ($pol->effective_until !== null && $pol->effective_until->isPast()),
                ]);
            });

        return response()->json(['success' => true, 'data' => $policies]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'document_type' => ['required', 'in:perwako,sk,juknis,se'],
            'number' => ['required', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:255'],
            'issued_date' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:issued_date'],
            'status' => ['required', 'in:active,expired,revoked'],
            'summary' => ['nullable', 'string'],
            'flagship_program_ids' => ['nullable', 'array'],
            'flagship_program_ids.*' => ['uuid', 'exists:flagship_programs,id'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:15360'],
        ]);

        $policy = PolicyDocument::query()->create([
            ...collect($data)->except(['file', 'flagship_program_ids'])->all(),
            'created_by' => $request->user()->id,
        ]);

        if (! empty($data['flagship_program_ids'])) {
            $policy->flagshipPrograms()->sync($data['flagship_program_ids']);
        }

        if ($request->hasFile('file')) {
            $policy->addMedia($request->file('file'))->toMediaCollection('policy_file');
        }

        return response()->json([
            'success' => true,
            'data' => array_merge($policy->load(['flagshipPrograms:id,code,name', 'media'])->toArray(), [
                'media_url' => $policy->getFirstMediaUrl('policy_file') ?: null,
            ]),
        ], 201);
    }

    public function update(Request $request, PolicyDocument $policy): JsonResponse
    {
        $data = $request->validate([
            'document_type' => ['sometimes', 'in:perwako,sk,juknis,se'],
            'number' => ['sometimes', 'string', 'max:100'],
            'title' => ['sometimes', 'string', 'max:255'],
            'issued_date' => ['sometimes', 'date'],
            'effective_until' => ['nullable', 'date'],
            'status' => ['sometimes', 'in:active,expired,revoked'],
            'summary' => ['nullable', 'string'],
            'flagship_program_ids' => ['nullable', 'array'],
            'flagship_program_ids.*' => ['uuid', 'exists:flagship_programs,id'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:15360'],
        ]);

        $policy->update(collect($data)->except(['file', 'flagship_program_ids'])->all());

        if (array_key_exists('flagship_program_ids', $data)) {
            $policy->flagshipPrograms()->sync($data['flagship_program_ids'] ?? []);
        }

        if ($request->hasFile('file')) {
            $policy->addMedia($request->file('file'))->toMediaCollection('policy_file');
        }

        $fresh = $policy->fresh(['flagshipPrograms:id,code,name', 'media']);

        return response()->json([
            'success' => true,
            'data' => array_merge($fresh->toArray(), [
                'media_url' => $fresh->getFirstMediaUrl('policy_file') ?: null,
            ]),
        ]);
    }
}
