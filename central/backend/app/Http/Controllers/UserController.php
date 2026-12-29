<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    private const COMPANY_RULES = [
        'company_restricted' => 'sometimes|boolean',
        'company_ids'        => 'sometimes|array',
        'company_ids.*'      => 'integer|distinct|exists:companies,id',
    ];

    public function index(): JsonResponse
    {
        return response()->json(
            User::with('companies:id')->orderBy('name')->get()->map(fn (User $u) => $this->format($u))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'     => 'required|string|max:100',
            'email'    => 'required|email|unique:users,email',
            'password' => ['required', Password::min(8)],
            'role'     => 'required|in:admin,viewer',
            ...self::COMPANY_RULES,
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name'               => $data['name'],
                'email'              => $data['email'],
                'password'           => Hash::make($data['password']),
                'role'               => $data['role'],
                'company_restricted' => $data['company_restricted'] ?? false,
            ]);
            $user->companies()->sync($data['company_ids'] ?? []);

            return $user;
        });

        return response()->json($this->format($user), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name'     => 'sometimes|string|max:100',
            'email'    => "sometimes|email|unique:users,email,{$user->id}",
            'password' => ['sometimes', 'nullable', Password::min(8)],
            'role'     => 'sometimes|in:admin,viewer',
            ...self::COMPANY_RULES,
        ]);

        // Empêcher de se rétrograder soi-même
        if (isset($data['role']) && $request->user()->id === $user->id && $data['role'] !== 'admin') {
            return response()->json(['message' => 'Vous ne pouvez pas modifier votre propre rôle.'], 422);
        }

        if (!empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data) {
            $user->update(Arr::except($data, 'company_ids'));
            if (array_key_exists('company_ids', $data)) {
                $user->companies()->sync($data['company_ids']);
            }
        });

        return response()->json($this->format($user->fresh()));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json(['message' => 'Vous ne pouvez pas supprimer votre propre compte.'], 422);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'Utilisateur supprimé.']);
    }

    private function format(User $user): array
    {
        return [
            ...$user->only('id', 'name', 'email', 'role', 'created_at'),
            // Sans effet pour un admin, qui voit toujours tout.
            'company_restricted' => (bool) $user->company_restricted,
            'company_ids'        => $user->companies->pluck('id'),
        ];
    }
}
