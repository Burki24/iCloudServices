<?php

declare(strict_types=1);

ob_start();
require __DIR__ . '/account-protection.php';
ob_end_clean();

// Exercise the actual account form against persisted, synthetic sessions.
$inspect = static function (AccountFixtureModule $account) use ($check, $idOf, $attrs): array
{
    $before = $attrs($account);
    $configuration = IPS_GetConfiguration($idOf($account));
    $json = $account->GetConfigurationForm();
    $form = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    $check($attrs($account) === $before && IPS_GetConfiguration($idOf($account)) === $configuration && $account->transport->requests === [], 'Form rendering must keep all caches, settings, holds and attempts intact without HTTP.');
    foreach (['private-user', 'PRIVATE-PASSWORD', 'private-album', 'PRIVATE-SESSION', 'SYNTHETIC-SECRET'] as $private) {
        $check(!str_contains($json, $private), 'Account form must not include private fixture data.');
    }
    $properties = [];
    $named = [];
    $callbacks = [];
    $walk = static function (array $items, bool $settings) use (&$walk, &$named, &$callbacks, &$properties, $check): void
    {
        $check(array_is_list($items), 'Native form items must encode as JSON arrays.');
        foreach ($items as $item) {
            if (isset($item['name'])) {
                $check(!isset($named[$item['name']]), 'Duplicate field ' . $item['name']);
                $named[$item['name']] = $item;
                if ($settings && !in_array($item['type'], ['Label', 'ExpansionPanel'], true)) {
                    $properties[] = $item['name'];
                }
            }
            if (isset($item['onClick'])) {
                $check(!$settings, 'Service actions must be separate from saved settings.');
                $callbacks[] = $item['onClick'];
            }
            if (isset($item['items'])) {
                $walk($item['items'], $settings);
            }
        }
    };
    $walk($form['elements'], true);
    $walk($form['actions'], false);
    $registered = array_keys(json_decode($configuration, true, 512, JSON_THROW_ON_ERROR));
    sort($properties);
    sort($registered);
    $check($properties === $registered && !isset($named['Code']['value']) && $named['Code']['type'] === 'PasswordTextBox', 'Expose all and only registered settings, with a transient masked verification code.');
    $check(count(array_filter($callbacks, static fn ($call) => str_starts_with($call, 'ICAC_LoginFromForm('))) === 1, 'Sign in must occur exactly once.');
    foreach (['VerifyCode($id, $Code)', 'ResendCode($id)', 'RefreshDevices($id)', 'RefreshContacts($id)', 'RefreshPhotoAlbums($id)', 'Logout($id)', 'ResumeAccountRequests($id)', 'ClearAccountSecurityDiagnostics($id)', 'ClearAccountDiagnostics($id)'] as $call) {
        $check(in_array('ICAC_' . $call . ';', $callbacks, true), 'Missing callback ' . $call);
    }
    $check($form['elements'][0]['name'] === 'SessionSummary' && $named['SessionSummary']['bold'] && end($form['actions'])['name'] === 'PayPalDonation', 'Lead with session state and keep donations after diagnostics.');
    $check(!empty($named['LocalSession']['items'][2]['confirm']) && str_contains($named['LocalSession']['items'][2]['confirm'], 'photo'), 'Session removal must explain all cache consequences.');
    return [$named, array_column($form['actions'], null, 'name')];
};

$a = $newAccount();
[$fields, $actions] = $inspect($a);
$check(array_key_first($actions) === 'RefreshDeviceList' && !$fields['SignInHelp']['expanded'] && !$fields['TwoFactor']['visible'], 'Prioritize devices and collapse recovery for authenticated sessions.');
$check(str_contains($fields['RequestStatus']['caption'], 'Last device update') && $fields['LoadAlbums']['visible'] && !$fields['RefreshContactList']['visible'], 'Summarize cached status and active services.');
IPS_SetProperty($idOf($a), 'PauseRequests', true);
IPS_SetProperty($idOf($a), 'FastLocationUpdates', true);
IPS_SetProperty($idOf($a), 'EnableContacts', true);
IPS_SetProperty($idOf($a), 'EnablePhotos', false);
$a->ApplyChanges();
[$fields] = $inspect($a);
$check($fields['SystemSettings']['expanded'] && str_contains($fields['RequestStatus']['caption'], 'paused') && str_contains($fields['SessionSummary']['caption'], 'authenticated'), 'Show pause separately from the retained session.');
$check(str_contains($fields['LocationSettings']['caption'], '60 seconds') && $fields['RefreshContactList']['visible'] && !$fields['LoadAlbums']['visible'], 'Summaries and service actions follow applied settings.');

$a = $newAccount('signedOut');
$setAttribute($a, 'RetryAt', $a->clock + 720);
[$fields, $actions] = $inspect($a);
$check(isset($actions['SignIn']) && $fields['LoginWait']['visible'] && str_contains($fields['LoginWait']['caption'], '720'), 'Show direct sign-in and the Apple cooldown without starting a request.');
IPS_SetProperty($idOf($a), 'AllowAuthentication', false);
$a->ApplyChanges();
[$fields] = $inspect($a);
$check($fields['SystemSettings']['expanded'] && str_contains($fields['RequestStatus']['caption'], 'disabled'), 'A secondary system must explain why authentication is disabled.');

$a = $newAccount('awaiting2FA');
$setAttribute($a, 'AuthenticationAttempts', '{"login":[' . $a->clock . ']}');
[$fields, $actions] = $inspect($a);
$check(!isset($actions['SignIn']) && $fields['TwoFactor']['visible'] && $fields['TwoFactor']['expanded'] && !$fields['LoginWait']['visible'], 'Do not confuse the password cooldown with pending code verification.');
$setAttribute($a, 'Session', json_encode(['state' => 'awaiting2FA', 'challengeAt' => time() - 601], JSON_THROW_ON_ERROR));
[$fields, $actions] = $inspect($a);
$check(isset($actions['SignIn']) && !$fields['TwoFactor']['visible'] && str_contains($fields['AuthenticationResult']['caption'], 'expired'), 'Expired codes must lead back to sign-in.');
IPS_SetProperty($idOf($a), 'Enabled', false);
IPS_SetProperty($idOf($a), 'Password', '');
$a->ApplyChanges();
[$fields] = $inspect($a);
$check($fields['SystemSettings']['expanded'] && $fields['Credentials']['expanded'] && str_contains($fields['SessionSummary']['caption'], 'disabled'), 'Expose system settings and missing credentials during setup.');

echo "Native account form states, property coverage, callbacks and read-only rendering passed.\n";
