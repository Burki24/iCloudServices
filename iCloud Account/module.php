<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/CloudDebug.php';
require_once __DIR__ . '/../libs/AppleClient.php';
require_once __DIR__ . '/../libs/PhotosAccount.php';
require_once __DIR__ . '/../libs/ContactsAccount.php';
require_once __DIR__ . '/../libs/AccountProtection.php';
require_once __DIR__ . '/../libs/helper/ConfigurationFormHelper.php';
require_once __DIR__ . '/../libs/helper/DataFlowHelper.php';

class iCloudAccount extends IPSModuleStrict
{
    use \ICloudServices\CloudDebug;
    use \ICloudServices\PhotosAccount;
    use \ICloudServices\ContactsAccount;
    use \ICloudServices\AccountProtection;
    use \Burki24\SymconModuleHelper\ConfigurationFormHelper;
    use \Burki24\SymconModuleHelper\DataFlowHelper;

    private const REQUEST_DATA = '{1E60F0BE-03E4-4AA4-A1CE-AA838725A4E2}';
    private const NOTIFICATION_DATA = '{FCE7780F-9520-4E52-92F3-60034FFAED6D}';

    /** Registers account settings and restart-safe, account-private state. */
    public function Create(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        {
            parent::Create();
            $this->RegisterPhotosAccount();
            $this->RegisterContactsAccount();
            $this->RegisterAccountProtection();
            $this->RegisterPropertyBoolean('Enabled', false);
            $this->RegisterPropertyString('Username', '');
            $this->RegisterPropertyString('Password', '');
            $this->RegisterPropertyInteger('RefreshInterval', 300);
            $this->RegisterPropertyBoolean('FastLocationUpdates', false);
            $this->RegisterAttributeInteger('LastLocationRequest', 0);
            $this->RegisterAttributeString('Session', '{}');
            $this->RegisterAttributeString('DeviceCache', '{"devices":[],"updatedAt":0}');
            $this->RegisterAttributeString('CredentialFingerprint', '');
            $this->RegisterAttributeString('LastError', '');
            $this->RegisterAttributeInteger('RetryAt', 0);
            $this->RegisterTimer('Refresh', 0, 'ICAC_RefreshDevices($_IPS["TARGET"]);');
        }, true);
    }

    /** Applies settings without logging in or performing any network request. */
    public function ApplyChanges(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        {
            parent::ApplyChanges();
            if (!IPS_SemaphoreEnter('ICloudServices.' . $this->InstanceID, 1000)) {
                $this->CloudDebugProblem('busy', __FUNCTION__, __LINE__);
                return;
            }
            try {
                if ($this->ReadPropertyBoolean('PauseRequests') !== $this->ReadAttributeBoolean('WasRequestsPaused')) {
                    $this->WriteAttributeBoolean('WasRequestsPaused', $this->ReadPropertyBoolean('PauseRequests'));
                    $this->RecordAccountDiagnostic($this->ReadPropertyBoolean('PauseRequests') ? 'pause' : 'resume', 0, 'ok');
                }
                $fingerprint = $this->credentialFingerprint();
                if ($fingerprint !== $this->ReadAttributeString('CredentialFingerprint')) {
                    $this->clearState();
                    $this->WriteAttributeString('CredentialFingerprint', $fingerprint);
                }
                if (!$this->ReadPropertyBoolean('Enabled')) {
                    $this->clearState();
                }
                if (!$this->ReadPropertyBoolean('EnableContacts')) {
                    $this->ClearContactsState();
                }
                if (!$this->ReadPropertyBoolean('EnablePhotos')) {
                    $this->ClearPhotoState();
                }
                else {
                    try {
                        $this->ApplyPhotoStorageConfiguration();
                    } catch (Throwable) {
                        $this->WriteAttributeString('PhotoError', $this->Translate('Photo cache unavailable or configured limits are invalid.'));
                    }
                }
                $this->updateState();
            } finally {
                IPS_SemaphoreLeave('ICloudServices.' . $this->InstanceID);
            }
            $this->notifyChildren();
        }, true);
    }

    /** @return string Local form state only; never contacts Apple. */
    public function GetConfigurationForm(): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): string
        {
            $form = $this->LoadConfigurationForm();
            $session = $this->readSession();
            $state = $session['state'] ?? 'signedOut';
            if (!in_array($state, ['signedOut', 'authenticated', 'awaiting2FA', 'expired'], true)) {
                $state = 'expired';
            }
            $challengeExpired = $state === 'awaiting2FA' && (int) ($session['challengeAt'] ?? 0) < time() - 600;
            if ($challengeExpired) {
                $state = 'expired';
            }
            $block = $this->ReadAttributeString('AccountBlock');
            $form['elements'] = $this->accountSettings($form['elements'], $state, $block);
            $actions = $this->accountFormActions($form['actions'], $state, $block);
            if ($challengeExpired && $block === '') {
                $actions['AuthenticationResult']['caption'] = $this->errorMessage('challengeExpired');
            }
            $donation = $actions['PayPalDonation'];
            unset($actions['PayPalDonation']);
            $form['actions'] = array_values($actions);
            $rows = json_decode($this->GetAccountDiagnostics(), true, 512, JSON_THROW_ON_ERROR);
            foreach ($rows as &$row) {
                $row['time'] = date('Y-m-d H:i:s', $row['time']);
            }
            unset($row);
            $securityRows = json_decode($this->GetAccountSecurityDiagnostics(), true, 512, JSON_THROW_ON_ERROR);
            foreach ($securityRows as &$row) {
                $row['time'] = date('Y-m-d H:i:s', $row['time']);
                $row['reason'] = match ($row['reason']) {
                    'ok'                   => $this->Translate('Successful'),
                    'verificationRequired' => $this->Translate('Verification code required'),
                    'sessionReused'        => $this->Translate('Existing session reused'),
                    'sessionFresh'         => $this->Translate('New sign-in started without previous session data'),
                    default                => $this->errorMessage($row['reason'])
                };
            }
            unset($row);
            $form['actions'][] = ['type' => 'ExpansionPanel', 'caption' => $this->Translate('Account security (last 200 events, 30 days)'), 'items' => [
                ['type' => 'Label', 'caption' => $this->Translate('Sign-ins, account reviews and failures are retained separately from routine reads. Only known Apple error codes are stored; no response messages or account data.')],
                ['type'       => 'List', 'name' => 'AccountSecurityList', 'rowCount' => 8, 'add' => false, 'delete' => false,
                    'columns' => array_map(fn ($name) => ['caption' => $this->Translate($name), 'name' => $name, 'width' => $name === 'reason' ? 'auto' : '150px'], ['time', 'operation', 'httpStatus', 'reason', 'appleCode', 'waitSeconds']), 'values' => $securityRows],
                ['type' => 'Button', 'caption' => $this->Translate('Clear security history'), 'onClick' => 'ICAC_ClearAccountSecurityDiagnostics($id);', 'confirm' => $this->Translate('Delete security evidence? Holds, cooldowns and attempt limits remain unchanged.')]
            ]];
            $form['actions'][] = ['type' => 'ExpansionPanel', 'caption' => $this->Translate('Account diagnostics (last 50 entries)'), 'items' => [
                ['type' => 'List', 'name' => 'AccountDiagnosticList', 'rowCount' => 8, 'add' => false, 'delete' => false, 'columns' => array_map(fn ($name) => ['caption' => $this->Translate($name), 'name' => $name, 'width' => $name === 'operation' || $name === 'reason' ? 'auto' : '150px'], ['time', 'operation', 'httpStatus', 'reason', 'waitSeconds']), 'values' => $rows],
                ['type' => 'Button', 'caption' => $this->Translate('Clear diagnostic history'), 'onClick' => 'ICAC_ClearAccountDiagnostics($id);', 'confirm' => $this->Translate('Clear diagnostic history? Waiting periods and limits are unaffected.')]
            ]];
            $form['actions'][] = $donation;
            return $this->EncodeConfigurationForm($form);
        });
    }

    /** @return bool True if explicit login and subsequent device inventory succeeded. */
    public function Login(): bool
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): bool
        {
            return $this->operate('login');
        });
    }

    /** The form may release a local hold only after the user explicitly confirms recovery. */
    public function LoginFromForm(bool $ConfirmedRecovery): bool
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($ConfirmedRecovery): bool
        {
            if ($ConfirmedRecovery && $this->ReadAttributeString('AccountBlock') !== '' && !$this->ReadPropertyBoolean('PauseRequests') && $this->ReadPropertyBoolean('AllowAuthentication')) {
                $this->ResumeAccountRequests();
            }
            return $this->Login();
        });
    }

    /** @param string $Code Six digits from a trusted Apple device. @return bool Authentication and inventory success. */
    public function VerifyCode(string $Code): bool
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($Code): bool
        {
            return $this->operate('verify', $Code);
        });
    }

    /** @return bool True if a trusted-device code was requested successfully. */
    public function ResendCode(): bool
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): bool
        {
            return $this->operate('resend');
        });
    }

    /** @return bool True if inventory was stored; optional fast mode also requests a fresh position. */
    public function RefreshDevices(): bool
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): bool
        {
            return $this->operate('devices');
        });
    }

    /** @return string Normalized cached inventory envelope without tokens or account credentials. */
    public function GetDevices(): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): string
        {
            $data = $this->inventory();
            $this->CloudDebugSnapshot($data, __FUNCTION__, __LINE__);
            return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        });
    }

    /** Deletes local session/cache and stops requests; does not revoke the Apple account. */
    public function Logout(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        {
            if (!IPS_SemaphoreEnter('ICloudServices.' . $this->InstanceID, 1000)) {
                $this->CloudDebugProblem('busy', __FUNCTION__, __LINE__);
                return;
            }
            try {
                $this->clearState();
                $this->updateState();
            } finally {
                IPS_SemaphoreLeave('ICloudServices.' . $this->InstanceID);
            }
            $this->notifyChildren();
            $this->ReloadForm();
        }, true);
    }

    /** @param string $JSONString Allowlisted child command. @return string Sanitized inventory or action result. */
    public function ForwardData(string $JSONString): string
    {
        return $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($JSONString): string
        {
            try {
                $request = $this->DecodeDataFlowMessage($JSONString, self::REQUEST_DATA);
                if (in_array($request['Command'] ?? '', ['GetContacts', 'GetContact', 'RefreshContacts'], true)) {
                    return json_encode($this->ForwardContactsRequest($request), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
                if (in_array($request['Command'] ?? '', ['GetPhotoAlbums', 'RefreshPhotoAlbums', 'SyncPhotoAlbum', 'GetPhotoPage', 'GetPhotoImage', 'GetPhotoImagePage'], true)) {
                    return json_encode($this->ForwardPhotosRequest($request), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
                if (($request['Command'] ?? '') === 'PlaySound') {
                    if (!is_string($request['DeviceID'] ?? null) || array_diff(array_keys($request), ['DataID', 'Command', 'DeviceID']) !== []) {
                        throw new InvalidArgumentException();
                    }
                    return json_encode($this->performDeviceAction($request['DeviceID'], 'PlaySound'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
                if (($request['Command'] ?? '') === 'ActivateLostMode') {
                    if (($request['Confirmed'] ?? null) !== true
                        || array_diff(array_keys($request), ['DataID', 'Command', 'DeviceID', 'Confirmed', 'PhoneNumber', 'Message', 'NewPasscode']) !== []) {
                        throw new InvalidArgumentException();
                    }
                    foreach (['DeviceID', 'PhoneNumber', 'Message', 'NewPasscode'] as $field) {
                        if (!is_string($request[$field] ?? null)) {
                            throw new InvalidArgumentException();
                        }
                    }
                    return json_encode($this->performDeviceAction($request['DeviceID'], 'ActivateLostMode', [
                        $request['PhoneNumber'], $request['Message'], $request['NewPasscode']
                    ]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
                if (($request['Command'] ?? '') === 'DeactivateLostMode') {
                    if (($request['Confirmed'] ?? null) !== true || !is_string($request['DeviceID'] ?? null)
                        || array_diff(array_keys($request), ['DataID', 'Command', 'DeviceID', 'Confirmed']) !== []) {
                        throw new InvalidArgumentException();
                    }
                    return json_encode($this->performDeviceAction($request['DeviceID'], 'DeactivateLostMode'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
                if (($request['Command'] ?? '') === 'RefreshDevices') {
                    if (!$this->RefreshDevices()) {
                        $result = $this->inventory();
                        $result['success'] = false;
                        if ($result['error'] === '') {
                            $result['error'] = $this->Translate('Account request already running.');
                        }
                        return json_encode($result, JSON_THROW_ON_ERROR);
                    }
                } elseif (($request['Command'] ?? '') !== 'GetDevices') {
                    throw new InvalidArgumentException();
                }
                return $this->GetDevices();
            } catch (Throwable) {
                return json_encode(['success' => false, 'state' => 'error', 'devices' => [], 'updatedAt' => 0, 'error' => $this->Translate('Unsupported request.')], JSON_THROW_ON_ERROR);
            }
        });
    }

    /** @param string $Ident Explicit account action. @param mixed $Value Action payload. */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function () use ($Ident, $Value): void
        {
            match ($Ident) {
                'Login'                           => $this->Login(),
                'VerifyCode'                      => $this->VerifyCode(is_string($Value) ? $Value : ''),
                'ResendCode'                      => $this->ResendCode(),
                'RefreshDevices'                  => $this->RefreshDevices(),
                'RefreshContacts'                 => $this->RefreshContacts(),
                'Logout'                          => $this->Logout(),
                'ResumeAccountRequests'           => $this->ResumeAccountRequests(),
                'ClearAccountDiagnostics'         => $this->ClearAccountDiagnostics(),
                'ClearAccountSecurityDiagnostics' => $this->ClearAccountSecurityDiagnostics(),
                default                           => throw new InvalidArgumentException('Unsupported account action.')
            };
        }, true);
    }

    public function Destroy(): void
    {
        $this->CloudDebugCall(__FUNCTION__, __LINE__, function (): void
        { parent::Destroy(); }, true);
    }

    /** Transport seam for offline integration tests; production owns its cookie jar. */
    protected function CreateAppleClient(array $session): \ICloudServices\AppleClient
    {
        return new \ICloudServices\AppleClient(
            new \ICloudServices\AppleHttpClient($session['cookies'] ?? []),
            $session,
            fn ($operation, $status, $reason, $appleCode = '') => $this->RecordAccountDiagnostic($operation, $status, $reason, $appleCode),
            fn () => $this->ReserveAuthenticationAttempt('resend'),
            fn ($operation) => $this->CloudDebugAppleSending($operation)
        );
    }

    private function operate(string $operation, string $value = ''): bool
    {
        if (!IPS_SemaphoreEnter('ICloudServices.' . $this->InstanceID, 1000)) {
            $this->CloudDebugProblem('busy', __FUNCTION__, __LINE__);
            if ($operation !== 'devices') {
                $this->setAuthenticationFeedback($operation, 'busy');
            }
            return false;
        }
        $client = null;
        $success = false;
        $feedbackReason = 'internal';
        try {
            if (!$this->configurationValid()) {
                throw new \ICloudServices\AppleException('configuration');
            }
            if ($this->credentialFingerprint() !== $this->ReadAttributeString('CredentialFingerprint')) {
                $this->clearState();
                $this->WriteAttributeString('CredentialFingerprint', $this->credentialFingerprint());
            }
            $this->AssertAccountRequestsAllowed();
            $session = $this->readSession();
            $state = $session['state'] ?? 'signedOut';
            if ($operation === 'login' && $state === 'authenticated') {
                $this->RecordAccountDiagnostic('login', 0, 'sessionReused');
                $feedbackReason = 'sessionReused';
                return true;
            }
            if (in_array($operation, ['login', 'verify', 'resend'], true) && !$this->ReadPropertyBoolean('AllowAuthentication')) {
                throw new \ICloudServices\AppleException('authenticationDisabled');
            }
            if ($operation === 'login' && $state === 'awaiting2FA' && ($session['challengeAt'] ?? 0) > time() - 600) {
                throw new \ICloudServices\AppleException('challengePending');
            }
            if ($operation === 'verify' && preg_match('/\A[0-9]{6}\z/D', $value) !== 1) {
                throw new \ICloudServices\AppleException('codeFormat');
            }
            if (in_array($operation, ['login', 'verify'], true)) {
                $this->ReserveAuthenticationAttempt($operation);
            }
            // Select the session before cURL imports cookies, including on upgrades from older snapshots.
            $client = $this->CreateAppleClient($operation === 'login' ? [] : $session);
            if ($operation === 'login') {
                $this->RecordAccountDiagnostic('login', 0, 'sessionFresh');
                $state = $client->login(trim($this->ReadPropertyString('Username')), $this->ReadPropertyString('Password'));
            } elseif ($operation === 'verify') {
                $state = $client->verifyCode($value);
            } elseif ($operation === 'resend') {
                $client->sendCode();
                $state = 'awaiting2FA';
            } else {
                $state = $client->session()['state'];
            }
            if ($state === 'authenticated' && $operation !== 'resend') {
                $now = $this->AccountProtectionTime();
                $lastLocationRequest = $this->ReadAttributeInteger('LastLocationRequest');
                $locate = $operation === 'devices' && $this->ReadPropertyBoolean('FastLocationUpdates')
                    && ($lastLocationRequest === 0 || $now - $lastLocationRequest >= 60);
                if ($locate) {
                    // Reserve before HTTP, including failed requests; repeated clicks and restart must not bypass this limit.
                    $this->WriteAttributeInteger('LastLocationRequest', $now);
                    $this->DebugFlowEvent(__FUNCTION__, __LINE__, 'AKTION', 'Eine frische Geräteposition wird bei Apple angefordert. Eine sofortige Ortung ist nicht garantiert; die GPS-Wechselbestätigung bleibt erhalten.');
                }
                $devices = $client->devices($locate);
                $this->WriteAttributeString('DeviceCache', json_encode(['devices' => $devices, 'updatedAt' => time()], JSON_THROW_ON_ERROR));
                $success = true;
            } elseif ($operation === 'resend') {
                $success = true;
            }
            $this->WriteAttributeString('LastError', '');
            $this->WriteAttributeInteger('RetryAt', 0);
            $this->WriteAttributeString('RetryReason', '');
            $this->WriteAttributeInteger('TransientFailures', 0);
            $this->RecordAccountDiagnostic($operation, 0, $success ? 'ok' : ($state === 'awaiting2FA' ? 'verificationRequired' : 'authentication'));
            $feedbackReason = $success ? 'ok' : ($state === 'awaiting2FA' ? 'verificationRequired' : 'authentication');
        } catch (\ICloudServices\AppleException $exception) {
            $feedbackReason = $exception->reason;
            if (!in_array($exception->reason, ['requestsPaused', 'accountBlocked', 'challengePending', 'retryBackoff', 'authenticationDisabled'], true)) {
                $this->WriteAttributeString('LastError', $exception->reason);
            }
            $this->AccountRequestFailed($operation, $exception, $client !== null);
        } catch (Throwable) {
            // Do not forward exception text, response bodies or stack arguments.
            $this->WriteAttributeString('LastError', 'internal');
            $this->RecordAccountDiagnostic($operation, 0, 'internal');
        } finally {
            if ($client !== null) {
                $this->WriteAttributeString('Session', json_encode($client->session(), JSON_THROW_ON_ERROR));
            }
            $this->updateState();
            IPS_SemaphoreLeave('ICloudServices.' . $this->InstanceID);
            if ($operation !== 'devices') {
                $this->setAuthenticationFeedback($operation, $feedbackReason);
            }
        }
        $this->notifyChildren();
        if ($operation !== 'devices') {
            $this->ReloadForm();
        }
        return $success;
    }

    /** Device actions share account locking, membership checks, session state and cooldown. */
    private function performDeviceAction(string $deviceID, string $action, array $parameters = []): array
    {
        if (!IPS_SemaphoreEnter('ICloudServices.' . $this->InstanceID, 1000)) {
            $this->CloudDebugProblem('busy', __FUNCTION__, __LINE__);
            return ['success' => false, 'message' => $this->Translate('Account request already running.')];
        }
        $client = null;
        $success = false;
        $reason = '';
        try {
            if (!$this->configurationValid() || $this->credentialFingerprint() !== $this->ReadAttributeString('CredentialFingerprint')) {
                throw new \ICloudServices\AppleException('configuration');
            }
            $this->AssertAccountRequestsAllowed();
            if (($this->readSession()['state'] ?? '') !== 'authenticated') {
                throw new \ICloudServices\AppleException('authentication');
            }
            $cache = json_decode($this->ReadAttributeString('DeviceCache'), true, 512, JSON_THROW_ON_ERROR);
            $target = null;
            foreach ($cache['devices'] ?? [] as $device) {
                if (is_array($device) && ($device['id'] ?? null) === $deviceID) {
                    $target = $device;
                    break;
                }
            }
            if ($target === null || (int) ($cache['updatedAt'] ?? 0) <= 0) {
                throw new \ICloudServices\AppleException('deviceUnknown');
            }
            if (in_array($action, ['ActivateLostMode', 'DeactivateLostMode'], true) && ($target['details']['lostModeCapable'] ?? null) !== true) {
                throw new \ICloudServices\AppleException('lostModeUnsupported');
            }
            if ($action === 'ActivateLostMode') {
                if (($target['details']['lostModeEnabled'] ?? null) === true) {
                    throw new \ICloudServices\AppleException('lostModeActive');
                }
                \ICloudServices\AppleClient::validateLostModeInput(...$parameters);
            }
            $client = $this->CreateAppleClient($this->readSession());
            if ($action === 'ActivateLostMode') {
                $client->activateLostMode($deviceID, ...$parameters);
            } elseif ($action === 'DeactivateLostMode') {
                // Also permit a stop when the cache has not yet confirmed a pending activation.
                $client->deactivateLostMode($deviceID);
            } else {
                $client->playSound($deviceID);
            }
            $success = true;
            $this->WriteAttributeInteger('TransientFailures', 0);
            $this->RecordAccountDiagnostic($action, 0, 'ok');
        } catch (\ICloudServices\AppleException $exception) {
            $reason = $exception->reason;
            $this->AccountRequestFailed($action, $exception, $client !== null);
        } catch (Throwable) {
            $reason = 'internal';
            $this->RecordAccountDiagnostic($action, 0, 'internal');
        } finally {
            if ($client !== null) {
                $this->WriteAttributeString('Session', json_encode($client->session(), JSON_THROW_ON_ERROR));
            }
            $this->updateState();
            IPS_SemaphoreLeave('ICloudServices.' . $this->InstanceID);
        }
        if ($client !== null && ($client->session()['state'] ?? '') === 'expired') {
            $this->notifyChildren();
        }
        return ['success' => $success, 'message' => $success
            ? $this->Translate(match ($action) {
                'ActivateLostMode'   => 'Lost Mode request accepted by Apple. Activation is not confirmed; offline devices may activate it later. Check Find My before trying again.',
                'DeactivateLostMode' => 'Lost Mode stop request accepted by Apple. Deactivation is not confirmed; offline devices may process it later. The device may remain locked. Check Find My.',
                default              => 'Sound request accepted by Apple. Playback is not confirmed; offline devices may play it later.'
            })
            : $this->errorMessage($reason)];
    }

    /** Summaries describe applied settings only. Never copy credentials or device names into labels. */
    private function accountSettings(array $elements, string $state, string $block): array
    {
        $fields = array_column($elements, null, 'name');
        $enabled = $this->ReadPropertyBoolean('Enabled');
        $paused = $this->ReadPropertyBoolean('PauseRequests');
        $allow = $this->ReadPropertyBoolean('AllowAuthentication');
        $fields['SessionSummary']['caption'] = $enabled
            ? $this->Translate('Session state') . ' · ' . $this->Translate($state)
            : $this->Translate('Account disabled');
        $fields['RequestStatus']['caption'] = match (true) {
            !$enabled                  => $this->Translate('Apply settings before signing in.'),
            $paused                    => $this->Translate('Apple requests paused (session retained)'),
            $block !== ''              => $this->Translate('Account requests stopped: manual review required'),
            !$allow                    => $this->Translate('New authentication disabled on this system'),
            $state === 'authenticated' => $this->deviceUpdateSummary(),
            default                    => ''
        };
        $fields['RequestStatus']['visible'] = $fields['RequestStatus']['caption'] !== '';
        $fields['SystemSettings']['expanded'] = !$enabled || $paused || (!$allow && $state !== 'authenticated');
        $fields['Credentials']['expanded'] = trim($this->ReadPropertyString('Username')) === '' || $this->ReadPropertyString('Password') === '' || $block === 'credentials';
        $fields['LocationSettings']['caption'] = $this->Translate('Devices and location') . ' · ' . ($this->ReadPropertyBoolean('FastLocationUpdates')
            ? $this->Translate('Fast mode · 60 seconds')
            : sprintf($this->Translate('Every %d seconds'), $this->ReadPropertyInteger('RefreshInterval')));
        foreach (['PhotoSettings' => 'EnablePhotos', 'ContactSettings' => 'EnableContacts'] as $name => $property) {
            $fields[$name]['caption'] = $this->Translate($fields[$name]['caption']) . ' · ' . $this->Translate($this->ReadPropertyBoolean($property) ? 'Read only' : 'Off');
        }
        return array_values($fields);
    }

    private function deviceUpdateSummary(): string
    {
        $updated = (int) (json_decode($this->ReadAttributeString('DeviceCache'), true)['updatedAt'] ?? 0);
        return $updated > 0 ? sprintf($this->Translate('Last device update · %s'), date('Y-m-d H:i:s', $updated)) : $this->Translate('No device data yet');
    }

    /** Keep one sign-in action. Promote it only when a new sign-in is the next step. */
    private function accountFormActions(array $items, string $state, string $block): array
    {
        $items = $this->SetFormFieldVisibility($items, ['TwoFactor'], $state === 'awaiting2FA');
        $items = $this->SetFormFieldVisibility($items, ['RecoveryInstructions', 'ReleaseHint', 'ReleaseHold'], $block !== '');
        $items = $this->SetFormFieldVisibility($items, ['LoadAlbums'], $this->ReadPropertyBoolean('EnablePhotos'));
        $items = $this->SetFormFieldVisibility($items, ['RefreshContactList'], $this->ReadPropertyBoolean('EnableContacts'));
        $actions = array_column($items, null, 'name');
        $actions['AuthenticationResult']['caption'] = $this->GetBuffer('AuthenticationFeedback')
            ?: $this->errorMessage($block ?: $this->ReadAttributeString('LastError'));
        $actions['PhotoResult']['caption'] = $this->ReadAttributeString('PhotoError');
        $actions['ContactResult']['caption'] = $this->errorMessage($this->ReadAttributeString('ContactsError'));
        foreach (['PhotoResult', 'ContactResult'] as $field) {
            $actions[$field]['visible'] = $actions[$field]['caption'] !== '';
        }
        $actions['SignInHelp']['expanded'] = $block !== '';
        if ($block !== '') {
            $actions['SignIn']['onClick'] = 'ICAC_LoginFromForm($id, true);';
            $actions['SignIn']['confirm'] = $this->Translate('Have you checked the Apple account? Release the local hold and start one sign-in attempt? Pauses, cooldowns and attempt limits remain in effect.');
            if ($block === 'accountLocked') {
                $actions['SignInHelp']['caption'] = $this->Translate('Check your Apple account');
            }
        }
        if ($block !== '' || in_array($state, ['authenticated', 'awaiting2FA'], true)) {
            $actions['SignInHelp']['items'][] = $actions['SignIn'];
            unset($actions['SignIn']);
        }
        $actions['SignInHelp']['items'][] = $actions['ReleaseHint'];
        $actions['SignInHelp']['items'][] = $actions['ReleaseHold'];
        unset($actions['ReleaseHint'], $actions['ReleaseHold']);
        if ($state === 'authenticated' && $block === '' && !$this->ReadPropertyBoolean('PauseRequests')) {
            $actions = ['RefreshDeviceList' => $actions['RefreshDeviceList']] + $actions;
        }
        try {
            $wait = max($this->AuthenticationWait('login'), $this->ReadAttributeInteger('RetryAt') - $this->AccountProtectionTime());
            $message = sprintf($this->Translate('Wait before signing in · %d seconds at form load'), $wait);
        } catch (\ICloudServices\AppleException) {
            $wait = null;
            $message = $this->Translate('Login wait unavailable. Check account protection.');
        }
        $actions['LoginWait']['visible'] = $wait !== 0 && (isset($actions['SignIn']) || $block !== '');
        $actions['LoginWait']['caption'] = $message;
        $actions['AccountProtection']['items'][0]['caption'] = $message;
        return $actions;
    }

    private function configurationValid(): bool
    {
        return $this->ReadPropertyBoolean('Enabled') && trim($this->ReadPropertyString('Username')) !== ''
            && $this->ReadPropertyString('Password') !== '' && $this->ReadPropertyInteger('RefreshInterval') >= 60
            && $this->ReadPropertyInteger('RefreshInterval') <= 86400;
    }

    private function credentialFingerprint(): string
    {
        return hash('sha256', json_encode([$this->ReadPropertyString('Username'), $this->ReadPropertyString('Password')], JSON_THROW_ON_ERROR));
    }

    private function readSession(): array
    {
        $session = json_decode($this->ReadAttributeString('Session'), true);
        return is_array($session) ? $session : [];
    }

    private function clearState(): void
    {
        $this->SetBuffer('AuthenticationFeedback', '');
        $this->ClearPhotoState();
        $this->ClearContactsState();
        $this->WriteAttributeString('Session', '{}');
        $this->WriteAttributeString('DeviceCache', '{"devices":[],"updatedAt":0}');
        $this->WriteAttributeString('LastError', '');
        // Deliberately preserve protection counters, blocks and Apple cooldowns.
    }

    private function inventory(): array
    {
        $cache = json_decode($this->ReadAttributeString('DeviceCache'), true);
        $cache = is_array($cache) ? $cache : ['devices' => [], 'updatedAt' => 0];
        $state = (string) ($this->readSession()['state'] ?? 'signedOut');
        if (!$this->ReadPropertyBoolean('Enabled') || $this->credentialFingerprint() !== $this->ReadAttributeString('CredentialFingerprint')) {
            $cache = ['devices' => [], 'updatedAt' => 0];
            $state = 'signedOut';
        }
        $error = $this->ReadAttributeString('AccountBlock') ?: $this->ReadAttributeString('LastError');
        $success = $this->configurationValid() && $state === 'authenticated' && $error === '' && (int) ($cache['updatedAt'] ?? 0) > 0;
        return ['success' => $success, 'state' => $state, 'updatedAt' => (int) ($cache['updatedAt'] ?? 0), 'devices' => $cache['devices'] ?? [],
            'error'       => $this->errorMessage($error !== '' ? $error : ($success ? '' : 'authentication'))];
    }

    private function updateState(): void
    {
        $this->CloudDebugTimer('Refresh', 0, __FUNCTION__, __LINE__);
        $this->CloudDebugTimer('ContactsRefresh', 0, __FUNCTION__, __LINE__);
        if (!$this->ReadPropertyBoolean('Enabled')) {
            $this->CloudDebugStatus(IS_INACTIVE, __FUNCTION__, __LINE__);
            return;
        }
        if (!$this->configurationValid()) {
            $this->CloudDebugStatus(201, __FUNCTION__, __LINE__);
            return;
        }
        if (!extension_loaded('curl') || !extension_loaded('bcmath')) {
            $this->CloudDebugStatus(205, __FUNCTION__, __LINE__);
            return;
        }
        if ($this->ReadPropertyBoolean('PauseRequests') || $this->ReadAttributeString('AccountBlock') !== '') {
            $this->CloudDebugStatus($this->ReadPropertyBoolean('PauseRequests') ? 207 : 208, __FUNCTION__, __LINE__);
            return;
        }
        $state = $this->readSession()['state'] ?? 'signedOut';
        $error = $this->ReadAttributeString('LastError');
        if ($state === 'authenticated') {
            $this->UpdateContactsTimer();
            $interval = $this->ReadPropertyBoolean('FastLocationUpdates') ? 60 : $this->ReadPropertyInteger('RefreshInterval');
            $seconds = max($interval, $this->ReadAttributeInteger('RetryAt') - $this->AccountProtectionTime());
            $this->CloudDebugTimer('Refresh', $seconds * 1000, __FUNCTION__, __LINE__);
        }
        $status = match (true) {
            !$this->ReadPropertyBoolean('AllowAuthentication') && $state !== 'authenticated' && $this->ReadAttributeInteger('RetryAt') <= $this->AccountProtectionTime() => 211,
            $this->ReadAttributeInteger('RetryAt') > $this->AccountProtectionTime() && in_array($this->ReadAttributeString('RetryReason'), ['network', 'server'], true)  => 210,
            $this->ReadAttributeInteger('RetryAt') > $this->AccountProtectionTime()                                                                                      => 206,
            in_array($error, ['loginLimited', 'codeLimited', 'resendLimited'], true)                                                                                     => 209,
            $state === 'awaiting2FA'                                                                                                                                     => 202,
            $state === 'expired'                                                                                                                                         => 203,
            $error !== ''                                                                                                                                                => 204,
            $state === 'authenticated'                                                                                                                                   => IS_ACTIVE,
            default                                                                                                                                                      => IS_INACTIVE
        };
        $this->CloudDebugStatus($status, __FUNCTION__, __LINE__);
    }

    private function notifyChildren(): void
    {
        $data = $this->inventory();
        $this->DebugFlowEvent(__FUNCTION__, __LINE__, 'SENDEN', 'Der normalisierte Kontodatenstand wird an verbundene Kindinstanzen übergeben. Sitzung und private Nutzdaten werden nicht protokolliert.', ['Geräteanzahl' => count($data['devices']), 'Verfügbar' => $data['success']]);
        $this->SendDataToChildren($this->EncodeDataFlowMessage(self::NOTIFICATION_DATA, $data));
    }

    private function errorMessage(string $reason): string
    {
        return $this->Translate(match ($reason) {
            ''                         => '',
            'configuration'            => 'Enable the account and enter valid credentials and interval.',
            'dependency'               => 'PHP extensions curl and bcmath are required.',
            'credentials'              => 'Apple rejected the sign-in credentials. This does not prove that the password is wrong. Check or unlock the account in a browser before trying again.',
            'authentication'           => 'Sign in to the Apple account first.',
            'authenticationIncomplete' => 'Apple has not completed authentication (HTTP 202). This is not a successful sign-in or proof of an invalid code. Check the account in an iCloud browser session before trying again. No automatic retry was started.',
            'invalidCode'              => 'Apple rejected the verification code.',
            'codeFormat'               => 'Enter the six-digit verification code.',
            'challengeExpired'         => 'Verification has expired. Sign in again.',
            'rateLimited'              => 'Apple requests a pause. Try again later.',
            'retryBackoff'             => 'Requests are temporarily delayed after a connection or server failure. No new sign-in is needed.',
            'accessDenied'             => 'Apple denied access. Check the account in a browser.',
            'accountLocked'            => 'Apple reported a lock. Requests have stopped. Follow the instructions at iforgot.apple.com before signing in here again.',
            'accountReviewRequired'    => 'Apple requires an additional account security check. Open iCloud in a browser and complete the requested steps before resuming.',
            'termsRequired'            => 'Apple requires acceptance of updated iCloud terms. Review them in a browser before resuming. The module does not accept terms automatically.',
            'authenticationDisabled'   => 'New sign-ins and verification requests are disabled on this system. Existing sessions remain usable. Enable authentication only on the system where you intend to sign in.',
            'accountBlocked'           => 'The module has a local hold after an authentication rejection. This does not prove that Apple locked your account. Click Sign in and confirm recovery after checking your Apple account.',
            'busy'                     => 'Account request already running.',
            'requestsPaused'           => 'Apple requests are paused. The existing session and cache are retained.',
            'contactsDisabled'         => 'Enable read-only Contacts access in the connected account.',
            'contactsConfiguration'    => 'Set the Contacts interval between 900 and 604800 seconds.',
            'contactsUnavailable'      => 'Contacts are unavailable for this account. Check iCloud Contacts web access.',
            'contactsAccess'           => 'Apple denied Contacts access. Existing device and Photos access is retained.',
            'contactsLimit'            => 'The contact directory exceeds the supported size. The previous cache is retained.',
            'contactsWait'             => 'Wait at least 60 seconds between contact refresh attempts.',
            'loginLimited'             => 'Password login limit reached. Wait before trying again; logout does not reset this limit.',
            'codeLimited'              => 'Verification code limit reached. Wait before trying again.',
            'resendLimited'            => 'Code request limit reached. Wait before requesting another code.',
            'challengePending'         => 'A verification is already pending. Enter its code instead of signing in again.',
            'protectionState'          => 'Protection state is invalid. Requests remain stopped; contact the module maintainer.',
            'serviceUnavailable'       => 'Find My is unavailable for this account.',
            'network'                  => 'The Apple server could not be reached securely.',
            'server'                   => 'The Apple service is temporarily unavailable.',
            'endpoint'                 => 'Apple returned an unsupported service address.',
            'srp'                      => 'The Apple authentication challenge is unsupported or invalid.',
            'deviceUnknown'            => 'Device not in the authenticated account cache.',
            'soundRejected'            => 'Apple rejected the sound request.',
            'lostModeRejected'         => 'Apple rejected the Lost Mode request. Check Find My before trying again.',
            'lostModeStopRejected'     => 'Apple rejected the Lost Mode stop request. Check Find My before trying again.',
            'lostModeUnsupported'      => 'Lost Mode support is missing or unknown for this device. Check Find My.',
            'lostModeActive'           => 'Lost Mode is already enabled according to the account cache. Check Find My.',
            'lostModeInput'            => 'Check the contact number, message (maximum 160 characters) and optional new passcode (4 or 6 digits).',
            default                    => 'The Apple response could not be processed.'
        });
    }

    /** Fixed translated text only: no exception bodies, codes, identities, or session data. */
    private function setAuthenticationFeedback(string $operation, string $reason): void
    {
        $message = match ($reason) {
            'sessionReused'        => $this->Translate('Already signed in. The existing session is reused; no new password sign-in was sent.'),
            'verificationRequired' => $this->Translate('Sign-in requires a verification code. Enter the code from your trusted Apple device below.'),
            'ok'                   => $this->Translate(match ($operation) {
                'resume' => 'Local hold released. Click Sign in to continue. Existing pauses, cooldowns and attempt limits remain in effect.',
                'resend' => 'Verification code requested. Enter the new code below.',
                default  => 'Sign-in successful. The session is authenticated and the device list was loaded.'
            }),
            default => $this->Translate('Authentication action was not completed.') . ' ' . $this->errorMessage($reason)
        };
        $wait = max(0, $this->ReadAttributeInteger('RetryAt') - $this->AccountProtectionTime());
        $kind = match ($reason) {
            'loginLimited' => 'login', 'codeLimited' => 'verify', 'resendLimited' => 'resend', default => null
        };
        if ($kind !== null) {
            try {
                $wait = max($wait, $this->AuthenticationWait($kind));
            } catch (\ICloudServices\AppleException) {
                // The protection-state error is reported by the authentication action itself.
            }
        }
        if ($wait > 0) {
            $message .= ' ' . sprintf($this->Translate('Wait at least %d seconds before trying again.'), $wait);
        }
        $this->SetBuffer('AuthenticationFeedback', $message);
        $this->UpdateFormField('AuthenticationResult', 'caption', $message);
    }
}
