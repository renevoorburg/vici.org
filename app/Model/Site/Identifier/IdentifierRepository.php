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

    /**
     * A representative image for the /identifier/{key} page (og:image,
     * JSON-LD): the default image of the first published site carrying
     * the identifier type. Mirrors TagRepository::getRepresentativeImage
     * — identifiers have no strict-images variant.
     */
    public function getRepresentativeImage(int $typeId): ?string
    {
        $stmt = $this->db->prepare(
            "SELECT i.img_path
             FROM pnt_extid_lnk t
             JOIN points p ON p.pnt_id = t.pxl_pnt AND p.pnt_hide = 0
             JOIN pnt_img_lnk l ON l.pil_pnt = t.pxl_pnt AND l.pil_dflt = 1
             JOIN images i ON i.img_id = l.pil_img AND i.img_hide = 0 AND i.img_path <> ''
             WHERE t.pxl_type = :type
             ORDER BY t.pxl_pnt
             LIMIT 1"
        );
        $stmt->execute(['type' => $typeId]);
        $path = $stmt->fetchColumn();
        return $path !== false ? $path : null;
    }

}
