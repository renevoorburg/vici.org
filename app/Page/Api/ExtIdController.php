<?php

namespace Vici\Page\Api;

use Vici\DB\DBConnector;
use Vici\Identifiers\IdentifierTypeRepository;

class ExtIdController
{
    public function check(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $value = $_GET['value'] ?? '';
        if (!is_string($value) || strlen($value) > 2048) {
            http_response_code(400);
            echo json_encode(['error' => 'invalid or missing value']);
            return;
        }
        // optional scope: a value pasted in the /edit add-row is first
        // tried against the chosen type; the caller may retry unscoped so a
        // pasted URL can switch the row to a different type
        $repo = new IdentifierTypeRepository(new DBConnector());
        $typeKey = trim((string)($_GET['type'] ?? ''));
        $hit = null;
        if ($typeKey !== '') {
            $type = $repo->byKey($typeKey);
            $res = $type !== null ? $type->recognize($value) : null;
            if ($res !== null) {
                $hit = ['type' => $type] + $res;
            }
        } else {
            $hit = $repo->recognize($value);
        }

        echo json_encode([
            'valid'   => $hit !== null,
            'type'    => $hit !== null ? $hit['type']->key : null,
            'id'      => $hit['id'] ?? null,
            'url'     => $hit['url'] ?? null,
            'display' => $hit !== null ? $hit['type']->notation($hit['id']) : null,
        ]);
    }
}
