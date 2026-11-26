<?php
// Usage: php docs/migration/tools/inventory.php > docs/migration/inventory-data.md
// Reads legacy/ and the transport2 database (read-only) and prints one row per controller.
// Credentials come from Laravel's .env so nothing secret lives in this file.

$root = dirname(__DIR__, 3);
$env = [];
foreach (file($root.'/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if ($line[0] !== '#' && preg_match('/^([A-Z0-9_]+)=(.*)$/', $line, $kv)) {
        $env[$kv[1]] = trim($kv[2], '"');
    }
}
$pdo = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname={$env['DB_DATABASE']}", $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '');

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$tableSet = array_flip(array_map('strtolower', $tables));

// Module skeleton: management_type → controllers named in menu rows.
$moduleOf = [];
$rows = $pdo->query('SELECT mt.management_type_name AS module, LOWER(m.controller_name) AS controller
                     FROM menu m JOIN management_type mt ON mt.management_type_id = m.management_type_id')->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    $moduleOf[$r['controller']][$r['module']] = true;
}

// graphify community per controller file.
$community = [];
$graphFile = $root.'/graphify-out/graph.json';
if (is_file($graphFile)) {
    $graph = json_decode(file_get_contents($graphFile), true);
    foreach ($graph['nodes'] ?? [] as $node) {
        $src = $node['source_file'] ?? $node['src'] ?? '';
        if (preg_match('#controllers/([A-Za-z0-9_]+)\.php$#', $src, $m) && isset($node['community'])) {
            $community[strtolower($m[1])] = $node['community'];
        }
    }
}

$integrations = [
    'WhatsApp' => '/WhatsAppApi|whatsapp/i',
    'S3' => '/s3_upload|s3_delete|S3Client|s3_helper/i',
    'Firebase' => '/firebase|fcm_token|FCM/i',
    'Stripe' => '/Stripe/',
    'FaceAPI' => '/face_api|compare_two|known_faces|:5000/i',
    'OpenAI/Claude' => '/openai|anthropic|claude/i',
    'SurePass/KYC' => '/surepass|aadhaarkyc|aadhaar_kyc/i',
    'GoogleMaps' => '/maps\.googleapis|google_map/i',
    'PDF' => '/TCPDF|CustomPDF/i',
    'Spreadsheet' => '/PhpSpreadsheet|PHPExcel/i',
];

$tablePattern = '/(?:FROM|JOIN|INTO|UPDATE)\s+`?([a-zA-Z0-9_]+)`?|->(?:from|get|get_where|insert|update|delete|insert_record|update_record|select_fields_where)\(\s*[\'"]([a-zA-Z0-9_]+)[\'"]/i';
$staffIdPattern = '/(?:staff_id|admininfo\[[\'"]staff_id[\'"]\])\s*(?:==|!=|===|!==)\s*[\'"]?(\d+)|in_array\(\s*\$(?:this->)?staff_id\s*,\s*(?:array\(|\[)([0-9,\s\'"]+)/';

echo "| Controller | Module(s) | Community | KB | LOC | Public methods | Tables | Integrations | Hard-coded staff IDs |\n";
echo "|---|---|---|---|---|---|---|---|---|\n";

foreach (glob($root.'/legacy/application/controllers/*.php') as $file) {
    $name = basename($file, '.php');
    if (preg_match('/^\d|_\d|-\d|\.bak$|Dailyattendence1005|Pointsystem10-08|Price\+\+/', $name)) {
        continue; // historical snapshots, not active controllers (CLAUDE.md)
    }
    $code = file_get_contents($file);

    preg_match_all($tablePattern, $code, $tm);
    $used = array_unique(array_filter(array_map('strtolower', array_merge($tm[1], $tm[2])), fn ($t) => isset($tableSet[$t])));
    sort($used);

    preg_match_all($staffIdPattern, $code, $sm);
    $ids = array_unique(array_filter(array_merge($sm[1], preg_split('/[^0-9]+/', implode(',', $sm[2])))));
    sort($ids, SORT_NUMERIC);

    $found = [];
    foreach ($integrations as $label => $re) {
        if (preg_match($re, $code)) {
            $found[] = $label;
        }
    }

    printf("| %s | %s | %s | %d | %d | %d | %s | %s | %s |\n",
        $name,
        implode(', ', array_keys($moduleOf[strtolower($name)] ?? [])) ?: '—',
        $community[strtolower($name)] ?? '—',
        (int) round(filesize($file) / 1024),
        substr_count($code, "\n") + 1,
        preg_match_all('/\n\s*public\s+function\s+(?!__)/', $code),
        implode(', ', $used) ?: '—',
        implode(', ', $found) ?: '—',
        implode(', ', $ids) ?: '—'
    );
}
