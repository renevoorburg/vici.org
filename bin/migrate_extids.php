<?php
/**
 * Migrate external identifiers to the new structured model (IDENTIFIERS.md):
 *
 *   1. applies db/extids.sql (extid_types + pnt_extid_lnk) when missing
 *   2. seeds the type table — patterns are read verbatim from the legacy
 *      normalizer classes via reflection, so nothing is re-invented
 *   3. migrates the five pmeta_* type columns + the pmeta_extids <span> blob
 *      into pnt_extid_lnk rows
 *
 * Idempotent (INSERT IGNORE on the (pnt, type, norm) unique key); safe to
 * re-run. Unrecognized fragments are NOT stored — they land on the
 * exception list in the report, per the "no catch-all" policy.
 *
 * Run:          docker exec vici-novo-php php bin/migrate_extids.php
 * Dry run:      docker exec vici-novo-php php bin/migrate_extids.php --dry-run
 *               NOTE: --dry-run skips only the pnt_extid_lnk inserts. It
 *               still applies db/extids.sql, seeds extid_types (INSERT
 *               IGNORE) and writes the report file — those are idempotent.
 * Report file:  var/extid_exceptions.txt
 */

require __DIR__ . '/../vendor/autoload.php';

spl_autoload_register(function ($class) {
    $prefix = 'Vici\\';
    if (strncmp($class, $prefix, 5) === 0) {
        $file = __DIR__ . '/../app/' . str_replace('\\', '/', substr($class, 5)) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    }
});

$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        putenv(trim($k) . '=' . trim($v));
        $_ENV[trim($k)] = trim($v);
    }
}

$dryRun = in_array('--dry-run', $argv, true);
$db = new Vici\DB\DBConnector();

/* ---------- 1. tables ---------- */

$sqlFile = __DIR__ . '/../db/extids.sql';
$sql = file_get_contents($sqlFile);
$sql = preg_replace('/^--.*$/m', '', $sql);                    // strip comments
foreach (preg_split('/;\s*(\n|$)/', $sql) as $statement) {
    $statement = trim($statement);
    if ($statement !== '') {
        $db->query($statement);                                // CREATE TABLE IF NOT EXISTS
    }
}
// forward-compatible column adds for existing installs
$db->query("ALTER TABLE extid_types ADD COLUMN IF NOT EXISTS ext_notation VARCHAR(63) NULL AFTER ext_example");
echo "tables ok\n";

/* ---------- 2. seed extid_types ---------- */

// metadata per type; patterns come from the classes below / literal arrays
$seeds = [
    // key        class                                        label        example                    uri_template                                     rdf_predicate            sort
    ['pleiades',  Vici\Identifiers\Normalizers\Pleiades::class,  'Pleiades',  '12345',                   null,                                            'skos:exactMatch', 10],
    ['livius',    Vici\Identifiers\Normalizers\Livius::class,    'Livius',    'place=rome/rome-photos',  null,                                            'skos:exactMatch', 20],
    ['romaq',     Vici\Identifiers\Normalizers\Romaq::class,     'Romaq',     '215',                     null,                                            'skos:exactMatch', 30],
    ['dare',      Vici\Identifiers\Normalizers\Dare::class,      'DARE',      '10778',                   null,                                            'skos:exactMatch', 40],
    ['wikidata',  Vici\Identifiers\Normalizers\Wikidata::class,  'Wikidata',  'Q1636859',                'https://www.wikidata.org/entity/{id}',           'skos:exactMatch', 50],
    ['omnesviae', Vici\Identifiers\Normalizers\Omnesviae::class, 'Omnesviae', 'TPPlace1508',             null,                                            'skos:exactMatch', 60],
    ['mithraeum', Vici\Identifiers\Normalizers\Mithraeum::class, 'Mithraeum', 'monument=25',             null,                                            'skos:exactMatch', 70],
];

// extra types without a legacy class: [key, null, label, example,
// uri_template, rdf_predicate, sort, patterns, notation]
$extraSeeds = [
    // URL-less type for the archis:* fragments already living in the blob;
    // no URI → sdo:identifier PropertyValue route in RDF (IDENTIFIERS.md §2.4)
    ['archis', null, 'Archis', '26284', null, null, 80, [
        'valid_tag' => '/^archis\s*:\s*(?:monumentnummer\s*:\s*)?[0-9]+$/i',
        'valid_id'  => '/^[0-9]+$/',
        'tag_to_id' => [['/^archis\s*:\s*(?:monumentnummer\s*:\s*)?([0-9]+)$/i', '$1']],
    ], null],
    // RIB — Roman Inscriptions of Britain; corpus number → relatedMatch
    ['rib', null, 'RIB', '159', null, 'skos:relatedMatch', 90, [
        'valid_url'  => '/^https?:\/\/(?:www\.)?romaninscriptionsofbritain\.org\/inscriptions\/[0-9]+(?:\.[0-9]+)?[a-z]?\/?$/i',
        'valid_tag'  => '/^rib\s*[:= ]\s*[0-9]+(?:\.[0-9]+)?[a-z]?$/i',
        'valid_id'   => '/^[0-9]+(?:\.[0-9]+)?[a-z]?$/i',
        'url_to_tag' => [['/^https?:\/\/(?:www\.)?romaninscriptionsofbritain\.org\/inscriptions\/([0-9]+(?:\.[0-9]+)?[a-z]?)\/?$/i', 'rib:$1']],
        'tag_to_url' => [['/^rib\s*[:= ]\s*([0-9]+(?:\.[0-9]+)?[a-z]?)$/i', 'https://romaninscriptionsofbritain.org/inscriptions/$1']],
        'url_to_id'  => [['/^https?:\/\/(?:www\.)?romaninscriptionsofbritain\.org\/inscriptions\/([0-9]+(?:\.[0-9]+)?[a-z]?)\/?$/i', '$1']],
        'id_to_url'  => [['/^([0-9]+(?:\.[0-9]+)?[a-z]?)$/', 'https://romaninscriptionsofbritain.org/inscriptions/$1']],
    ], 'RIB {id}'],
    // AE — L'Année Épigraphique: annual citation (year, item), no per-record
    // URI → PropertyValue route in RDF. Stored normalized '2011_123' for
    // dedupe; id_display reshapes to the literary '2011, 123' on output.
    ['ae', null, 'AE', '2011, 123', null, null, 95, [
        'valid_tag'    => '/^(?:ae\s*[:= ]\s*|ae\s+)?(18[89][0-9]|19[0-9]{2}|20[0-9]{2}),\s*[0-9]{1,4}[a-z]?$/i',
        'valid_id'     => '/^(18[89][0-9]|19[0-9]{2}|20[0-9]{2})_[0-9]{1,4}[a-z]?$/i',
        'tag_to_id'    => [['/^(?:ae\s*[:= ]\s*|ae\s+)?(18[89][0-9]|19[0-9]{2}|20[0-9]{2}),\s*([0-9]{1,4}[a-z]?)$/i', '$1_$2']],
        'id_display'   => [['/_/', ', ']],
        'html_pattern' => '/.*/',
    ], 'AE {id}'],
    // Trismegistos places (TM Geo) — same place → exactMatch
    ['tm_geo', null, 'TM Geo', '1518', null, 'skos:exactMatch', 100, [
        'valid_url'  => '/^https?:\/\/(?:www\.)?trismegistos\.org\/place\/[1-9][0-9]*\/?$/i',
        'valid_tag'  => '/^tm[ _-]?geo\s*[:= ]\s*[1-9][0-9]*$/i',
        'valid_id'   => '/^[1-9][0-9]*$/',
        'tag_to_id'  => [['/^tm[ _-]?geo\s*[:= ]\s*([1-9][0-9]*)$/i', '$1']],
        'url_to_tag' => [['/^https?:\/\/(?:www\.)?trismegistos\.org\/place\/([1-9][0-9]*)\/?$/i', 'tm_geo:$1']],
        'tag_to_url' => [['/^tm[ _-]?geo\s*[:= ]\s*([1-9][0-9]*)$/i', 'https://www.trismegistos.org/place/$1']],
        'url_to_id'  => [['/^https?:\/\/(?:www\.)?trismegistos\.org\/place\/([1-9][0-9]*)\/?$/i', '$1']],
        'id_to_url'  => [['/^([1-9][0-9]*)$/', 'https://www.trismegistos.org/place/$1']],
    ], 'TM Geo {id}'],
    // Trismegistos texts (TM) — cited document → relatedMatch
    ['tm_text', null, 'TM', '12345', null, 'skos:relatedMatch', 110, [
        'valid_url'  => '/^https?:\/\/(?:www\.)?trismegistos\.org\/text\/[1-9][0-9]*\/?$/i',
        'valid_tag'  => '/^tm(?:[ _-]?text)?\s*[:= ]\s*[1-9][0-9]*$/i',
        'valid_id'   => '/^[1-9][0-9]*$/',
        'tag_to_id'  => [['/^tm(?:[ _-]?text)?\s*[:= ]\s*([1-9][0-9]*)$/i', '$1']],
        'url_to_tag' => [['/^https?:\/\/(?:www\.)?trismegistos\.org\/text\/([1-9][0-9]*)\/?$/i', 'tm_text:$1']],
        'tag_to_url' => [['/^tm(?:[ _-]?text)?\s*[:= ]\s*([1-9][0-9]*)$/i', 'https://www.trismegistos.org/text/$1']],
        'url_to_id'  => [['/^https?:\/\/(?:www\.)?trismegistos\.org\/text\/([1-9][0-9]*)\/?$/i', '$1']],
        'id_to_url'  => [['/^([1-9][0-9]*)$/', 'https://www.trismegistos.org/text/$1']],
    ], 'TM {id}'],
];

$patternsFromClass = function (string $class): array {
    $obj = new $class();
    $get = function (string $method) use ($obj) {
        $m = new ReflectionMethod($obj, $method);
        $m->setAccessible(true);
        return $m->invoke($obj);
    };
    return [
        'valid_url'  => $get('getValidUrlPattern'),
        'valid_tag'  => $get('getValidTagPattern'),
        'valid_id'   => $get('getValidIdPattern'),
        'url_to_tag' => $get('getUrlToTagPatternArray'),
        'tag_to_url' => $get('getTagToUrlPatternArray'),
        'url_to_id'  => $get('getUrlToIdPatternArray'),
        'id_to_url'  => $get('getIdToUrlPatternArray'),
    ];
};

$insType = $db->prepare("INSERT IGNORE INTO extid_types
    (ext_key, ext_label, ext_patterns, ext_example, ext_notation, ext_uri_template, ext_rdf_predicate, ext_status, ext_sort)
    VALUES (:key, :label, :patterns, :example, :notation, :uri_tpl, :rdf, 'input', :sort)");

$seeded = 0;
foreach (array_merge($seeds, $extraSeeds) as $s) {
    [$key, $class, $label, $example, $uriTpl, $rdf, $sort] = $s;
    $patterns = $class ? $patternsFromClass($class) : $s[7];
    $notation = $s[8] ?? null;
    // seeds are part of schema setup, not data migration — run them in
    // dry-run mode too (INSERT IGNORE keeps it harmless)
    $insType->execute([
        'key' => $key, 'label' => $label,
        'patterns' => json_encode($patterns, JSON_UNESCAPED_SLASHES),
        'example' => $example, 'notation' => $notation,
        'uri_tpl' => $uriTpl, 'rdf' => $rdf, 'sort' => $sort,
    ]);
    $seeded++;
}
echo "types seeded: $seeded\n";

/* ---------- 3. migrate values ---------- */

$typeRepo = new Vici\Identifiers\IdentifierTypeRepository($db);

// pmeta column → type key; column content is already the canonical id
$columnMap = [
    'pmeta_pleiades'  => 'pleiades',
    'pmeta_livius'    => 'livius',
    'pmeta_romaq'     => 'romaq',
    'pmeta_dare'      => 'dare',
    'pmeta_mithraeum' => 'mithraeum',
];

$insert = $db->prepare("INSERT IGNORE INTO pnt_extid_lnk (pxl_pnt, pxl_type, pxl_value, pxl_norm)
    VALUES (:pnt, :type, :value, :norm)");

$stats = ['rows' => 0, 'inserted' => 0, 'exceptions' => 0, 'per_type' => []];
$exceptions = [];

$addRow = function (int $pnt, Vici\Identifiers\IdentifierType $type, string $id, string $origin) use ($insert, &$stats, &$exceptions, $dryRun) {
    $id = trim($id);
    if ($id === '') return;
    if (!$type->isValidId($id)) {
        $exceptions[] = "$pnt\t$origin\t{$type->key}\t$id";
        $stats['exceptions']++;
        return;
    }
    $stats['per_type'][$type->key] = ($stats['per_type'][$type->key] ?? 0) + 1;
    if (!$dryRun) {
        $insert->execute([
            'pnt'   => $pnt,
            'type'  => $type->id,
            'value' => $id,
            'norm'  => mb_strtolower($id),
        ]);
        $stats['inserted'] += $insert->rowCount();
    } else {
        $stats['inserted']++;
    }
};

$stmt = $db->query("SELECT pmeta_pnt_id, pmeta_extids, pmeta_pleiades, pmeta_livius, pmeta_romaq, pmeta_dare, pmeta_mithraeum
    FROM pmetadata
    WHERE pmeta_extids > '' OR pmeta_pleiades > '' OR pmeta_livius > '' OR pmeta_romaq > '' OR pmeta_dare > '' OR pmeta_mithraeum > ''");

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $pnt = (int)$row['pmeta_pnt_id'];
    $stats['rows']++;

    // explicit id columns first — they take precedence over the blob
    foreach ($columnMap as $col => $key) {
        $value = trim((string)$row[$col]);
        if ($value === '' || $value === '0') continue;
        $type = $typeRepo->byKey($key);
        $addRow($pnt, $type, $value, "column:$col");
    }

    // the <span> blob: classify each fragment against every type in order
    $blob = (string)$row['pmeta_extids'];
    if ($blob !== '') {
        $fragments = mb_split('</span>', mb_ereg_replace('<span>', '', $blob));
        foreach ($fragments as $fragment) {
            $fragment = trim($fragment);
            if ($fragment === '') continue;
            $hit = $typeRepo->recognize($fragment);
            if ($hit) {
                $addRow($pnt, $hit['type'], $hit['id'], 'blob');
            } else {
                $exceptions[] = "$pnt\tblob\t-\t$fragment";
                $stats['exceptions']++;
            }
        }
    }
}

echo "pmetadata rows scanned : {$stats['rows']}\n";
echo "rows " . ($dryRun ? 'to insert' : 'inserted') . "  : {$stats['inserted']}\n";
foreach ($stats['per_type'] as $key => $n) {
    echo "  $key: $n\n";
}
echo "exceptions             : {$stats['exceptions']}\n";

$report = __DIR__ . '/../var/extid_exceptions.txt';
@mkdir(dirname($report), 0755, true);
file_put_contents($report, "pnt\torigin\ttype\tfragment\n" . implode("\n", $exceptions) . "\n");
echo "report: $report\n";
