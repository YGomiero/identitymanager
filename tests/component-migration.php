<?php
/** Exercise installer migration wiring with an in-memory database double. */
namespace Joomla\CMS {
    class Factory {
        public static object $db;
        public static function getContainer(): object { return new class {
            public function get(string $name): object { return Factory::$db; }
        }; }
    }
}
namespace {
define('_JEXEC', 1);
require dirname(__DIR__) . '/component/script.php';
class Query {
    public string $kind = 'select'; public array $conditions = []; public string $assignment = '';
    public function select($x): self { return $this; }
    public function from($x): self { return $this; }
    public function where($x): self { $this->conditions[] = $x; return $this; }
    public function update($x): self { $this->kind = 'update'; return $this; }
    public function set($x): self { $this->assignment = $x; return $this; }
}
class Database {
    public Query $query; public int $writes = 0; public bool $conflict = false;
    public string $params = '{"params":{"idp_enabled":1,"auto_link_by_email":0}}';
    public function createQuery(): Query { return new Query; }
    public function quoteName($x) { return $x; }
    public function quote($x): string { return "'" . str_replace("'", "''", $x) . "'"; }
    public function setQuery($q): self { $this->query = $q; return $this; }
    public function loadAssocList(): array {
        if (!in_array("type = 'component'", $this->query->conditions, true)
            || !in_array("element = 'com_identitymanager'", $this->query->conditions, true)) throw new \RuntimeException('Unscoped read');
        return [['extension_id' => 123, 'params' => $this->params]];
    }
    public function execute(): void {
        if (!in_array('extension_id = 123', $this->query->conditions, true)
            || !in_array('params = ' . $this->quote($this->params), $this->query->conditions, true)) throw new \RuntimeException('Unscoped or unconditional write');
        if ($this->conflict) return;
        $this->params = substr($this->query->assignment, strlen("params = '"), -1); $this->writes++;
    }
    public function getAffectedRows(): int { return $this->conflict ? 0 : 1; }
    public function getTableColumns($table): array { return ['code_challenge' => 'varchar']; }
}
$db = new Database; \Joomla\CMS\Factory::$db = $db;
$installer = new com_identitymanagerInstallerScript;
$installer->postflight('update', null);
if ($db->writes !== 1 || json_decode($db->params, true)['idp_enabled'] !== 1) throw new \RuntimeException('Migration did not run');
$installer->postflight('update', null);
$installer->postflight('uninstall', null);
if ($db->writes !== 1) throw new \RuntimeException('Repeated or uninstall writes');
$db->params = '{"params":{"idp_enabled":1}}'; $db->conflict = true;
try { $installer->postflight('update', null); throw new \LogicException('Conflict was ignored'); }
catch (\RuntimeException $e) { if (!str_contains($e->getMessage(), 'retry the update')) throw $e; }
echo "PASS: installer migration, scoped conditional write, repeat, uninstall and concurrent-save rejection\n";
}
