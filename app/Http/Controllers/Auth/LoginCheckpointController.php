<?php

namespace Pterodactyl\Http\Controllers\Auth;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Services\NodeAevor\LoginChallenge;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Pterodactyl\Models\User;
use Illuminate\Http\JsonResponse;
use PragmaRX\Google2FA\Google2FA;
use Illuminate\Support\Facades\Event;
use Illuminate\Contracts\Encryption\Encrypter;
use Pterodactyl\Events\Auth\ProvidedAuthenticationToken;
use Pterodactyl\Http\Requests\Auth\LoginCheckpointRequest;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;

class LoginCheckpointController extends AbstractLoginController
{
    private const TOKEN_EXPIRED_MESSAGE = 'The authentication token provided has expired, please refresh the page and try again.';

    /**
     * LoginCheckpointController constructor.
     */
    public function __construct(
        private Encrypter $encrypter,
        private Google2FA $google2FA,
        private ValidationFactory $validation,
    ) {
        parent::__construct();
    }

    /**
     * Handle a login where the user is required to provide a TOTP authentication
     * token. Once a user has reached this stage it is assumed that they have already
     * provided a valid username and password.
     *
     * @throws \PragmaRX\Google2FA\Exceptions\IncompatibleWithGoogleAuthenticatorException
     * @throws \PragmaRX\Google2FA\Exceptions\InvalidCharactersException
     * @throws \PragmaRX\Google2FA\Exceptions\SecretKeyTooShortException
     * @throws \Exception
     * @throws \Illuminate\Validation\ValidationException
     */
    public function __invoke(LoginCheckpointRequest $request): JsonResponse
    {
        if ($this->hasTooManyLoginAttempts($request)) {
            $this->sendLockoutResponse($request);
        }

        $details = $request->session()->get('auth_confirmation_token');
        if (!$this->hasValidSessionData($details)) {
            $this->sendFailedLoginResponse($request, null, self::TOKEN_EXPIRED_MESSAGE);
        }

        if (!hash_equals($request->input('confirmation_token') ?? '', $details['token_value'])) {
            $this->sendFailedLoginResponse($request);
        }

        // A row lock serializes factor consumption across PHP workers and browser sessions.
        $result = DB::transaction(function () use ($details, $request) {
            $user = User::query()->lockForUpdate()->find($details['user_id']);
            if (!$user || !$user->use_totp || !hash_equals(LoginChallenge::stamp($user), $details['credential_stamp'])) {
                return [null, false, false];
            }
            if (isset($details['nodeaevor_passkey_id'])) {
                $key=$user->passkeys()->whereKey($details['nodeaevor_passkey_id'])->lockForUpdate()->first();
                if (!\Pterodactyl\Services\NodeAevor\PasskeyPolicy::enabled($request) || !$key || !\Pterodactyl\Services\NodeAevor\PasskeyPolicy::eligible($user,$key)) { return [null,false,false]; }
            }
            if (isset($details['nodeaevor_external_id'])) {
                $provider=app(\Pterodactyl\Services\NodeAevor\ExternalProviders::class)->config($details['nodeaevor_external_provider']??'');
                $identity=DB::table('nodeaevor_external_identities')->where('id',$details['nodeaevor_external_id'])->lockForUpdate()->first();
                if (!\Pterodactyl\Services\NodeAevor\IdentityChallenges::secure($request) || !$provider || !$identity || !\Pterodactyl\Services\NodeAevor\ExternalIdentities::eligible($user,$identity,$provider)) { return [null,false,false]; }
            }
            $recovery = $request->input('recovery_token');
            if ($recovery !== null) {
                return [$user, $this->isValidRecoveryToken($user, $recovery), true];
            }
            $decrypted = $this->encrypter->decrypt($user->totp_secret);
            $step = $this->google2FA->getKeyRegeneration();
            $oldTimestamp = $user->totp_authenticated_at
                ? (int) floor($user->totp_authenticated_at->unix() / $step)
                : null;
            $verified = $this->google2FA->verifyKeyNewer(
                $decrypted, $request->input('authentication_code') ?? '', $oldTimestamp,
                config('pterodactyl.auth.2fa.window') ?? 1,
            );
            if ($verified === false) {
                return [$user, false, false];
            }
            // Preserve the actual accepted time-step, including a future-window OTP.
            $accepted = Carbon::createFromTimestamp((int) $verified * $step);
            $user->update(['totp_authenticated_at' => $accepted->greaterThan(Carbon::now()) ? $accepted : Carbon::now()]);
            return [$user, true, false];
        });
        [$user, $valid, $recovery] = $result;
        if (!$user) {
            $request->session()->forget('auth_confirmation_token');
            $this->sendFailedLoginResponse($request, null, self::TOKEN_EXPIRED_MESSAGE);
        }
        if ($valid) {
            Event::dispatch(new ProvidedAuthenticationToken($user, $recovery));
            return $this->sendLoginResponse($user, $request);
        }
        $this->sendFailedLoginResponse($request, $user, $recovery ? 'The recovery token provided is not valid.' : null);
    }

    /**
     * Determines if a given recovery token is valid for the user account. If we find a matching token
     * it will be deleted from the database.
     *
     * @throws \Exception
     */
    protected function isValidRecoveryToken(User $user, string $value): bool
    {
        foreach ($user->recoveryTokens()->lockForUpdate()->get() as $token) {
            if (password_verify($value, $token->token)) {
                return $user->recoveryTokens()->whereKey($token->id)->delete() === 1;
            }
        }

        return false;
    }

    /**
     * Determines if the data provided from the session is valid or not. This
     * will return false if the data is invalid, or if more time has passed than
     * was configured when the session was written.
     */
    protected function hasValidSessionData(?array $data): bool
    {
        $validator = $this->validation->make($data ?? [], [
            'user_id' => 'required|integer|min:1',
            'token_value' => 'required|string',
            'credential_stamp' => 'required|string|size:64',
            'expires_at' => 'required',
        ]);

        if ($validator->fails()) {
            return false;
        }

        if (!$data['expires_at'] instanceof CarbonInterface) {
            return false;
        }

        if ($data['expires_at']->isBefore(CarbonImmutable::now())) {
            return false;
        }

        return true;
    }
}
