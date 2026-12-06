<?php declare(strict_types=1);

namespace Vici\Identifiers;

use Vici\DB\DBConnector;
use PDO;

/**
 * Reads extid_types and caches them per request — the table is read often
 * and changed rarely (see IDENTIFIERS.md §4). Call clearCache() after any
 * admin change to the type table.
 */
class IdentifierTypeRepository
{
    private DBConnector $db;

    /** @var array<string, IdentifierType>|null keyed by ext_key */
    private ?array $types = null;

    public function __construct(DBConnector $db)
    {
        $this->db = $db;
    }

    private function load(): void
    {
        if ($this->types !== null) {
            return;
        }
        $this->types = [];
        $stmt = $this->db->query("SELECT * FROM extid_types ORDER BY ext_sort, ext_key");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $type = IdentifierType::fromRow($row);
            $this->types[$type->key] = $type;
        }
    }

    public function clearCache(): void
    {
        $this->types = null;
    }

    /** @return IdentifierType[] all types, in configured order */
    public function all(): array
    {
        $this->load();
        return array_values($this->types);
    }

    /** @return IdentifierType[] types allowed in the /edit dropdown */
    public function inputable(): array
    {
        return array_values(array_filter($this->all(), fn ($t) => $t->isInputable()));
    }

    public function byKey(string $key): ?IdentifierType
    {
        $this->load();
        return $this->types[$key] ?? null;
    }

    public function byId(int $id): ?IdentifierType
    {
        foreach ($this->all() as $type) {
            if ($type->id === $id) {
                return $type;
            }
        }
        return null;
    }

    /**
     * Classify a pasted fragment against every type in order — the same
     * first-match iteration the legacy NormalizersIndex order used.
     * Returns ['type' => IdentifierType, 'id' => string, 'url' => string] or null.
     */
    public function recognize(string $input): ?array
    {
        foreach ($this->all() as $type) {
            if (!$type->isDisplayable()) {
                continue;
            }
            $result = $type->recognize($input);
            if ($result !== null) {
                $result['type'] = $type;
                return $result;
            }
        }
        return null;
    }

    /** ext_id => number of linked rows in pnt_extid_lnk */
    public function usageCounts(): array
    {
        $counts = [];
        $stmt = $this->db->query("SELECT pxl_type, COUNT(*) AS n FROM pnt_extid_lnk GROUP BY pxl_type");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $counts[(int)$row['pxl_type']] = (int)$row['n'];
        }
        return $counts;
    }

    /** Insert or update a type row; returns ext_id. Caller re-reads afterwards. */
    public function saveType(array $data): int
    {
        $fields = ['ext_key', 'ext_label', 'ext_patterns', 'ext_example', 'ext_notation',
                   'ext_uri_template', 'ext_rdf_predicate', 'ext_status', 'ext_sort'];
        $params = [];
        foreach ($fields as $f) {
            $params[$f] = $data[$f] ?? null;
        }
        $id = (int)($data['ext_id'] ?? 0);
        if ($id > 0) {
            $set = implode(', ', array_map(fn($f) => "$f = :$f", $fields));
            $params['ext_id'] = $id;
            $this->db->prepare("UPDATE extid_types SET $set WHERE ext_id = :ext_id")->execute($params);
            return $id;
        }
        $cols = implode(', ', $fields);
        $marks = ':' . implode(', :', $fields);
        $this->db->prepare("INSERT INTO extid_types ($cols) VALUES ($marks)")->execute($params);
        return (int)$this->db->lastInsertId();
    }

    /** Delete a type — only when no identifiers link to it. */
    public function deleteType(int $id): bool
    {
        $counts = $this->usageCounts();
        if (($counts[$id] ?? 0) > 0) {
            return false;
        }
        $this->db->prepare("DELETE FROM extid_types WHERE ext_id = :id")->execute(['id' => $id]);
        return true;
    }
}
