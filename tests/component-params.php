<?php
/** No Joomla installation, database, network or secrets required. */
define('_JEXEC', 1);
require dirname(__DIR__) . '/component/script.php';
function check(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
}
$normalize = [com_identitymanagerInstallerScript::class, 'normalizeComponentParams'];
$legacy = ['params' => ['idp_enabled' => 1, 'force_verified_email' => 1,
    'auto_create_users' => 0, 'auto_link_by_email' => 0, 'connections_title' => 'Members']];
$fixed = $normalize($legacy);
check($fixed == $legacy['params'], 'Legacy options become the root options read by ComponentHelper');
check($normalize($fixed) === $fixed, 'Migration is idempotent');
check($normalize([]) === [], 'Fresh install remains unchanged');
$conflict = ['idp_enabled' => 0, 'auto_create_users' => 0, 'params' => ['idp_enabled' => 1, 'auto_create_users' => 1]];
check($normalize($conflict) === ['idp_enabled' => 0, 'auto_create_users' => 0], 'Explicit root denials win over nested enables');
$unknown = ['unrelated' => 'keep', 'params' => ['rules' => ['core.admin' => [2 => 1]], 'future_option' => 7, 'idp_enabled' => 1]];
$expected = $unknown; unset($expected['params']['idp_enabled']); $expected['idp_enabled'] = 1;
check($normalize($unknown) === $expected, 'ACL and unknown data are retained without promotion');
check($normalize(['params' => 'unexpected']) === ['params' => 'unexpected'], 'Malformed group is not promoted');
check($normalize(['idp_enabled' => null, 'params' => ['idp_enabled' => 1]]) === ['idp_enabled' => null], 'Explicit null is not replaced by enable');
