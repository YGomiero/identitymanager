<?php
/**
 * @package IdentityManager
 * @copyright (C) 2026 Yann Gomiero
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

/** Upgrade the prototype schema without replacing providers, secrets or links. */
class com_identitymanagerInstallerScript
{
    public function preflight($type, $parent): bool
    {
        if ($type === 'uninstall') { return true; }
        return version_compare(JVERSION, '6.0.0', '>=') && version_compare(PHP_VERSION, '8.3.0', '>=') && extension_loaded('curl') && extension_loaded('openssl');
    }
    public function postflight($type, $parent): void
    {
        if ($type === 'uninstall') { return; }
        $db = \Joomla\CMS\Factory::getContainer()->get('DatabaseDriver');
        $this->migrateComponentParams($db);
        $columns = $db->getTableColumns('#__identitymanager_oauth_codes');
        if (!isset($columns['code_challenge'])) {
            $db->setQuery("ALTER TABLE " . $db->quoteName('#__identitymanager_oauth_codes') . " ADD code_challenge VARCHAR(128) NOT NULL DEFAULT ''")->execute();
        }
    }

    /** Flatten options saved by the old config.xml without overriding explicit root values. */
    public static function normalizeComponentParams(array $params): array
    {
        if (!isset($params['params']) || !is_array($params['params'])) { return $params; }
        // Never migrate ACL rules or unknown keys from the legacy group.
        foreach (['connections_title', 'connections_intro', 'log_retention_days',
            'store_refresh_tokens', 'force_verified_email', 'auto_create_users',
            'auto_link_by_email', 'idp_enabled', 'idp_verified_email'] as $key) {
            if (!array_key_exists($key, $params['params'])) { continue; }
            if (!array_key_exists($key, $params)) { $params[$key] = $params['params'][$key]; }
            unset($params['params'][$key]);
        }
        if ($params['params'] === []) { unset($params['params']); }
        return $params;
    }

    private function migrateComponentParams($db): void
    {
        $query = $db->createQuery()->select($db->quoteName(['extension_id', 'params']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_identitymanager'));
        $rows = $db->setQuery($query)->loadAssocList();
        foreach ($rows as $row) {
            $raw = (string) $row['params'];
            if ($raw === '') { continue; }
            $params = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($params)) { continue; }
            $normalized = self::normalizeComponentParams($params);
            if ($normalized === $params) { continue; }
            $query = $db->createQuery()->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote(json_encode($normalized, JSON_THROW_ON_ERROR)))
                ->where($db->quoteName('extension_id') . ' = ' . (int) $row['extension_id'])
                // Do not overwrite options saved concurrently by an administrator.
                ->where($db->quoteName('params') . ' = ' . $db->quote($raw));
            $db->setQuery($query)->execute();
            if ($db->getAffectedRows() !== 1) {
                throw new \RuntimeException('Identity Manager options changed during migration; retry the update.');
            }
        }
    }

}
