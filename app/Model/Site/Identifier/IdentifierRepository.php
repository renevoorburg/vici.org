<?php

namespace Vici\Model\Site\Identifier;

use Vici\DB\DBConnector;
use PDO;
use Vici\Identifiers\IdentifierType;

class IdentifierRepository
{
    private DBConnector $db;

    public function __construct(DBConnector $db)
    {
        $this->db = $db;
    }

    /**
     * All external identifiers of a site: one row per (type, value) from
     * the value table joined with its type definition (IDENTIFIERS.md).
     * Types marked 'inactive' are skipped; 'display'-only legacy types
     * still show. Identifiers without a derived URI (e.g. corpus numbers)
     * get an empty uri — renderers must show the qname as plain text.
     */
    public function findBySite(int $id): ?IdentifierCollection
    {
        $stmt = $this->db->prepare("
            SELECT t.*, l.pxl_value
            FROM pnt_extid_lnk l
            JOIN extid_types t ON t.ext_id = l.pxl_type
            WHERE l.pxl_pnt = :site_id AND t.ext_status != 'inactive'
            ORDER BY t.ext_sort, l.pxl_value
        ");
        $stmt->execute(['site_id' => $id]);

        $identifiers = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $type = IdentifierType::fromRow($row);
            $identifier = new Identifier();
            $identifier->type = $type;
            $identifier->value = $row['pxl_value'];
            $identifier->prefix = $type->key;
            $identifier->namespace = '';
            $identifier->uri = $type->uri($row['pxl_value']) ?? '';
            $identifiers[] = $identifier;
        }
        return new IdentifierCollection($identifiers);
    }

}
