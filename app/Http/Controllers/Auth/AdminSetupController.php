<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AdminSetupController extends Controller
{
    public function create(): Response
    {
        if (! $this->setupEnabled()) {
            abort(404);
        }

        return response()->view('auth.admin-setup')
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->setupEnabled()) {
            return $this->reply(['message' => 'Unavailable.'], 404);
        }

        $expected = (string) config('app.admin_setup_token', '');
        $provided = (string) $request->header('X-Admin-Setup-Token', '');
        if (! hash_equals($expected, $provided)) {
            return $this->reply(['message' => 'Setup authorization failed.'], 403);
        }

        try {
            if (! $this->schemaReady()) {
                return $this->reply(['message' => 'Administrator schema is unavailable. No data was changed.'], 503);
            }

            $action = $request->input('action');
            if ($action === 'create') {
                return $this->createAdministrator($request);
            }

            if ($action === 'reset') {
                return $this->resetAdministrator($request);
            }

            return $this->reply(['message' => 'Choose create or reset.'], 422);
        } catch (Throwable) {
            // Avoid logging exception messages or request data from a credential setup request.
            return $this->reply(['message' => 'Setup failed. Check the production database connection and schema.'], 503);
        }
    }

    private function createAdministrator(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'action' => ['required', 'in:create'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $email = mb_strtolower(trim($data['email']));
        $created = DB::transaction(function () use ($data, $email): bool {
            $registry = DB::table('admin_registry')->where('id', 1)->lockForUpdate()->first();
            if (! $registry || $registry->user_id || User::where('is_admin', true)->exists() || User::where('email', $email)->exists()) {
                return false;
            }

            $user = User::create([
                'name' => trim($data['name']),
                'email' => $email,
                'password' => Hash::make($data['password']),
            ]);
            $user->forceFill(['is_admin' => true])->save();
            DB::table('admin_registry')->where('id', 1)->update(['user_id' => $user->id, 'updated_at' => now()]);

            return true;
        });

        return $created
            ? $this->reply(['message' => 'Administrator created.'], 201)
            : $this->reply(['message' => 'An administrator or matching account already exists. No data was changed.'], 409);
    }

    private function resetAdministrator(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'action' => ['required', 'in:reset'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
            'confirm_reset' => ['required', 'accepted'],
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $email = mb_strtolower(trim($data['email']));
        $changed = DB::transaction(function () use ($data, $email): bool {
            $admin = User::where('email', $email)->where('is_admin', true)->lockForUpdate()->first();
            if (! $admin) {
                return false;
            }

            $admin->forceFill(['password' => Hash::make($data['password'])])->save();

            return true;
        });

        return $changed
            ? $this->reply(['message' => 'The existing administrator password was reset.'], 200)
            : $this->reply(['message' => 'No administrator with that email exists. No data was changed.'], 404);
    }

    private function validated(Request $request, array $rules): array|JsonResponse
    {
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return $this->reply(['message' => 'Please check the submitted fields.', 'errors' => $validator->errors()], 422);
        }

        return $validator->validated();
    }

    private function schemaReady(): bool
    {
        return Schema::hasTable('users')
            && Schema::hasColumn('users', 'name')
            && Schema::hasColumn('users', 'email')
            && Schema::hasColumn('users', 'password')
            && Schema::hasColumn('users', 'is_admin')
            && Schema::hasTable('admin_registry')
            && Schema::hasColumn('admin_registry', 'user_id');
    }

    private function setupEnabled(): bool
    {
        $token = (string) config('app.admin_setup_token', '');
        $environment = strtolower((string) config('app.env', ''));

        return in_array($environment, ['production', 'prod'], true) && strlen($token) >= 32;
    }

    private function reply(array $body, int $status): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
