<?php
require __DIR__ . '/config.php';

function conectar(): PDO {
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    $dsn = 'mysql:host=' . DB_HOST . ';charset=utf8mb4';
    try {
        $pdo = new PDO("$dsn;dbname=" . DB_NAME, DB_USER, DB_PASS, $opt);
    } catch (PDOException $e) {
        if ($e->getCode() != 1049) throw $e;          // 1049 = la base de datos no existe
        $tmp = new PDO($dsn, DB_USER, DB_PASS, $opt);
        $tmp->exec('CREATE DATABASE `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = new PDO("$dsn;dbname=" . DB_NAME, DB_USER, DB_PASS, $opt);
    }
    if (!$pdo->query("SHOW TABLES LIKE 'restaurantes'")->fetch()) {
        crear_tablas($pdo);
        sembrar($pdo);
    }
    return $pdo;
}

function crear_tablas(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS restaurantes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL, cocina VARCHAR(40) NOT NULL, ciudad VARCHAR(60) NOT NULL,
        direccion VARCHAR(150), telefono VARCHAR(20), precio TINYINT NOT NULL DEFAULT 2,
        descripcion TEXT, emoji VARCHAR(10), apertura TIME NOT NULL, cierre TIME NOT NULL,
        aforo INT NOT NULL DEFAULT 30
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS platos (
        id INT AUTO_INCREMENT PRIMARY KEY, restaurante_id INT NOT NULL,
        nombre VARCHAR(100) NOT NULL, precio DECIMAL(6,2) NOT NULL,
        FOREIGN KEY (restaurante_id) REFERENCES restaurantes(id) ON DELETE CASCADE
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS resenas (
        id INT AUTO_INCREMENT PRIMARY KEY, restaurante_id INT NOT NULL,
        autor VARCHAR(60) NOT NULL, puntuacion TINYINT NOT NULL, comentario VARCHAR(300),
        creada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (restaurante_id) REFERENCES restaurantes(id) ON DELETE CASCADE
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS reservas (
        id INT AUTO_INCREMENT PRIMARY KEY, restaurante_id INT NOT NULL,
        nombre VARCHAR(80) NOT NULL, telefono VARCHAR(20) NOT NULL,
        fecha DATE NOT NULL, hora TIME NOT NULL, personas TINYINT NOT NULL,
        codigo CHAR(6) NOT NULL UNIQUE, creada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (restaurante_id, fecha, hora),
        FOREIGN KEY (restaurante_id) REFERENCES restaurantes(id) ON DELETE CASCADE
    )");
}

function sembrar(PDO $pdo): void {
    $datos = [
        ['La Taberna del Puerto','Andaluza','Huelva','Av. Muelle de Levante 12','959 123 456',2,'Pescado fresco y tapas tradicionales frente a la ría.','🦐','12:00','23:00',40,[['Gambas blancas de Huelva',16],['Choco frito',12],['Tarta de queso',6]]],
        ['Casa Nonna','Italiana','Sevilla','C/ Betis 45','954 222 333',2,'Pasta artesanal y pizzas al horno de leña.','🍝','13:00','23:30',35,[['Tagliatelle al ragú',13],['Pizza margherita',10],['Tiramisú',6]]],
        ['Sakura','Japonesa','Madrid','C/ Fuencarral 88','910 555 777',3,'Sushi y cocina japonesa de temporada.','🍣','13:00','23:00',28,[['Menú nigiri (10 uds)',24],['Ramen tonkotsu',14],['Mochi variado',7]]],
        ['El Rincón Verde','Vegetariana','Huelva','C/ Concepción 7','959 765 432',1,'Platos vegetales, de proximidad y de temporada.','🥗','12:00','22:00',24,[['Bowl de quinoa',9],['Hamburguesa de lentejas',10],['Brownie vegano',5]]],
        ['Asador Los Pinos','Carnes','Sevilla','Ctra. de Castilleja km 2','955 888 111',3,'Carnes a la brasa y una buena bodega.','🥩','13:00','23:00',50,[['Chuletón (kg)',48],['Presa ibérica',19],['Flan casero',5]]],
        ['Tacos y Mezcal','Mexicana','Madrid','C/ Ponzano 21','911 333 999',1,'Tacos, nachos y cócteles de mezcal.','🌮','12:30','00:00',32,[['Tacos al pastor (3)',9],['Guacamole con nachos',8],['Margarita',8]]],
    ];
    $pool = [['Marta',5,'Excelente servicio y comida deliciosa.'],['Javier',4,'Muy buen ambiente, repetiremos.'],['Lucía',4,'Raciones generosas, algo de espera.']];

    $r = $pdo->prepare('INSERT INTO restaurantes (nombre,cocina,ciudad,direccion,telefono,precio,descripcion,emoji,apertura,cierre,aforo) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $p = $pdo->prepare('INSERT INTO platos (restaurante_id,nombre,precio) VALUES (?,?,?)');
    $s = $pdo->prepare('INSERT INTO resenas (restaurante_id,autor,puntuacion,comentario) VALUES (?,?,?,?)');
    foreach ($datos as $i => $d) {
        $r->execute(array_slice($d, 0, 11));
        $id = (int)$pdo->lastInsertId();
        foreach ($d[11] as $pl) $p->execute([$id, $pl[0], $pl[1]]);
        foreach ($pool as $k => $rv) $s->execute([$id, $rv[0], max(3, $rv[1] - (($i + $k) % 2)), $rv[2]]);
    }
}
