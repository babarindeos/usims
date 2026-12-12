<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Self-service password reset for local passwords. The reply never says whether an account exists.
 * The link goes through the notification service (template `auth.password_reset`), expires after
 * the broker's configured time and works once; a reset signs the account out everywhere.
 */
class PasswordResetController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $user = User::where('email', $data['email'])->first();

        if ($user && $user->isActive()) {
            Password::sendResetLink(['email' => $user->email], function (User $user, string $token) {
                $link = rtrim(config('app.frontend_url'), '/').'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]);
                $this->notifications->send('auth.password_reset', $user, ['name' => $user->name, 'link' => $link, 'minutes' => config('auth.passwords.users.expire')]);
            });
        }

        return response()->json(['status' => 'If an active account uses this address, a reset link has been sent to it.']);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'], 'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->mixedCase()->numbers()],
        ]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            app(AuditLogger::class)->record('password_reset', $user, null, ['by' => 'self-service']);
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'This reset link is invalid or has expired. Ask for a new one.']);
        }

        return response()->json(['status' => 'Your password has been changed. Sign in with the new password.']);
    }
}
