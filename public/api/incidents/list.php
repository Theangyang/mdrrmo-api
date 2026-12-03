
<?php
declare(strict_types=1);

/**
 * MDRRMO Emergency Response System
 * Retrieve emergency incident reports.
 *
 * Endpoint: GET /api/incidents/list.php
 */

// --------------------------------------------------
// 1. CORS AND RESPONSE HEADERS
// --------------------------------------------------

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// --------------------------------------------------
// 2. HANDLE PREFLIGHT REQUEST
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// --------------------------------------------------
// 3. ALLOW ONLY GET REQUESTS
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use GET to retrieve incident reports.'
    ]);

    exit;
}

try {

    // --------------------------------------------------
    // 4. LOAD DATABASE CONNECTION
    // --------------------------------------------------

    // Correct PHP directory constant: __DIR__
    $databaseFile = dirname(__DIR__, 3) . '/src/db_connection.php';

    if (!is_file($databaseFile)) {
        throw new RuntimeException(
            'Database connection file was not found: ' . $databaseFile
        );
    }

    if (!is_readable($databaseFile)) {
        throw new RuntimeException(
            'Database connection file is not readable.'
        );
    }

    require_once $databaseFile;

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException(
            'getDatabaseConnection() function is not available.'
        );
    }

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'Database connection did not return a PDO instance.'
        );
    }

    // --------------------------------------------------
    // 5. READ OPTIONAL FILTERS
    // --------------------------------------------------

    $status = isset($_GET['status'])
        ? trim((string) $_GET['status'])
        : '';

    $type = isset($_GET['type'])
        ? trim((string) $_GET['type'])
        : '';

    $limit = isset($_GET['limit'])
        ? (int) $_GET['limit']
        : 100;

    $limit = max(1, min($limit, 500));

    // --------------------------------------------------
    // 6. BUILD READ-ONLY SQL QUERY
    // --------------------------------------------------

    $sql = "
        SELECT
            incident_id AS id,
            emergency_type,
            description,
            persons_affected,
            latitude,
            longitude,
            gps_accuracy,
            photo_path AS photo,
            status,
            reported_at AS created_at
        FROM public.emergency_incidents
        WHERE 1 = 1
    ";

    $params = [];

    if ($status !== '') {
        $sql .= " AND status = :status";
        $params[':status'] = $status;
    }

    if ($type !== '') {
        $sql .= " AND emergency_type = :type";
        $params[':type'] = $type;
    }

    $sql .= "
        ORDER BY reported_at DESC NULLS LAST, incident_id DESC
        LIMIT :limit
    ";

    // --------------------------------------------------
    // 7. EXECUTE QUERY
    // --------------------------------------------------

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);

    $stmt->execute();

    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 8. FORMAT RESPONSE DATA
    // --------------------------------------------------

    foreach ($incidents as &$incident) {

        $incident['id'] = (int) $incident['id'];

        $incident['persons_affected'] =
            (int) $incident['persons_affected'];

        $incident['latitude'] =
            $incident['latitude'] !== null
                ? (float) $incident['latitude']
                : null;

        $incident['longitude'] =
            $incident['longitude'] !== null
                ? (float) $incident['longitude']
                : null;

        $incident['gps_accuracy'] =
            $incident['gps_accuracy'] !== null
                ? (float) $incident['gps_accuracy']
                : null;
    }

    unset($incident);

    // --------------------------------------------------
    // 9. RETURN SUCCESS RESPONSE
    // --------------------------------------------------

    http_response_code(200);

    echo json_encode([
        'success' => true,
        'message' => 'Emergency reports retrieved successfully.',
        'count' => count($incidents),
        'data' => $incidents
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    // --------------------------------------------------
    // 10. LOG ERROR
    // --------------------------------------------------

    error_log(
        'MDRRMO incident list API error: ' . $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to retrieve incident reports. Check the Render server logs.'
    ]);
}
