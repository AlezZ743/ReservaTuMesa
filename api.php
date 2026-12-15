<?php
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');

function out($d, int $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

try { $pdo = conectar(); }
catch (Throwable $e) { out(['error' => 'No se pudo conectar a MySQL. Revisa config.php'], 500); }

$a  = $_GET['action'] ?? '';
$in = json_decode(file_get_contents('php://input'), true) ?? [];

function franjas(array $r): array {
    $f = []; $t = strtotime($r['apertura']); $fin = strtotime($r['cierre']);
    if ($fin <= $t) $fin += 86400;
    for ($t; $t <= $fin - 3600; $t += 3600) $f[] = date('H:i', $t);
    return $f;
}
function ocupadas(PDO $pdo, int $id, string $fecha): array {
    $q = $pdo->prepare("SELECT TIME_FORMAT(hora,'%H:%i') h, SUM(personas) n FROM reservas WHERE restaurante_id=? AND fecha=? GROUP BY hora");
    $q->execute([$id, $fecha]);
    return array_column($q->fetchAll(), 'n', 'h');
}

switch ($a) {
case 'restaurantes':
    $orden = ['valoracion' => 'valoracion DESC', 'precio' => 'r.precio ASC', 'nombre' => 'r.nombre ASC'][$_GET['orden'] ?? ''] ?? 'valoracion DESC';
    $q = '%' . trim($_GET['q'] ?? '') . '%'; $c = $_GET['cocina'] ?? '';
    $st = $pdo->prepare("SELECT r.id,r.nombre,r.cocina,r.ciudad,r.precio,r.descripcion,r.emoji,
            ROUND(AVG(s.puntuacion),1) valoracion, COUNT(s.id) num_resenas
        FROM restaurantes r LEFT JOIN resenas s ON s.restaurante_id=r.id
        WHERE (r.nombre LIKE ? OR r.ciudad LIKE ? OR r.cocina LIKE ?) AND (? = '' OR r.cocina = ?)
        GROUP BY r.id ORDER BY $orden");
    $st->execute([$q, $q, $q, $c, $c]);
    out($st->fetchAll());

case 'restaurante':
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM restaurantes WHERE id=?'); $st->execute([$id]);
    $r = $st->fetch() or out(['error' => 'No existe'], 404);
    $st = $pdo->prepare('SELECT nombre,precio FROM platos WHERE restaurante_id=?'); $st->execute([$id]);
    $r['platos'] = $st->fetchAll();
    $st = $pdo->prepare('SELECT autor,puntuacion,comentario,DATE(creada) fecha FROM resenas WHERE restaurante_id=? ORDER BY creada DESC, id DESC LIMIT 10'); $st->execute([$id]);
    $r['resenas'] = $st->fetchAll();
    $st = $pdo->prepare('SELECT ROUND(AVG(puntuacion),1) FROM resenas WHERE restaurante_id=?'); $st->execute([$id]);
    $r['valoracion'] = $st->fetchColumn();
    out($r);

case 'disponibilidad':
    $id = (int)($_GET['id'] ?? 0); $fecha = $_GET['fecha'] ?? '';
    $st = $pdo->prepare('SELECT aforo,apertura,cierre FROM restaurantes WHERE id=?'); $st->execute([$id]);
    $r = $st->fetch() or out(['error' => 'No existe'], 404);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) out(['error' => 'Fecha no válida'], 400);
    $ocu = ocupadas($pdo, $id, $fecha); $res = [];
    foreach (franjas($r) as $h) {
        $libres = $r['aforo'] - ($ocu[$h] ?? 0);
        if ($fecha < date('Y-m-d') || ($fecha === date('Y-m-d') && $h <= date('H:i'))) $libres = 0;
        $res[] = ['hora' => $h, 'libres' => max(0, $libres)];
    }
    out($res);

case 'reservar':
    $id = (int)($in['restaurante_id'] ?? 0); $nombre = trim($in['nombre'] ?? ''); $tel = trim($in['telefono'] ?? '');
    $fecha = $in['fecha'] ?? ''; $hora = $in['hora'] ?? ''; $pers = (int)($in['personas'] ?? 0);
    if ($nombre === '' || mb_strlen($nombre) > 80)           out(['error' => 'Nombre no válido'], 400);
    if (!preg_match('/^[0-9+ ]{9,15}$/', $tel))              out(['error' => 'Teléfono no válido'], 400);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $fecha < date('Y-m-d')) out(['error' => 'Fecha no válida'], 400);
    if ($pers < 1 || $pers > 12)                             out(['error' => 'Entre 1 y 12 personas'], 400);

    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT aforo,apertura,cierre FROM restaurantes WHERE id=? FOR UPDATE'); $st->execute([$id]);   // bloqueo anti-overbooking
    $r = $st->fetch();
    if (!$r || !in_array($hora, franjas($r), true)) { $pdo->rollBack(); out(['error' => 'Horario no válido'], 400); }
    if ($r['aforo'] - (ocupadas($pdo, $id, $fecha)[$hora] ?? 0) < $pers) { $pdo->rollBack(); out(['error' => 'No quedan plazas en esa franja'], 409); }
    $codigo = strtoupper(bin2hex(random_bytes(3)));
    $pdo->prepare('INSERT INTO reservas (restaurante_id,nombre,telefono,fecha,hora,personas,codigo) VALUES (?,?,?,?,?,?,?)')
        ->execute([$id, $nombre, $tel, $fecha, $hora, $pers, $codigo]);
    $pdo->commit();
    out(['ok' => true, 'codigo' => $codigo]);

case 'resena':
    $id = (int)($in['restaurante_id'] ?? 0); $autor = trim($in['autor'] ?? '');
    $punt = (int)($in['puntuacion'] ?? 0); $com = trim($in['comentario'] ?? '');
    if ($autor === '' || mb_strlen($autor) > 60 || $punt < 1 || $punt > 5 || mb_strlen($com) > 300) out(['error' => 'Datos no válidos'], 400);
    $pdo->prepare('INSERT INTO resenas (restaurante_id,autor,puntuacion,comentario) VALUES (?,?,?,?)')->execute([$id, $autor, $punt, $com]);
    out(['ok' => true]);

case 'cancelar':
    $st = $pdo->prepare('DELETE FROM reservas WHERE codigo=? AND telefono=?');
    $st->execute([strtoupper(trim($in['codigo'] ?? '')), trim($in['telefono'] ?? '')]);
    $st->rowCount() ? out(['ok' => true]) : out(['error' => 'No se encontró esa reserva'], 404);
}
out(['error' => 'Acción no válida'], 400);
