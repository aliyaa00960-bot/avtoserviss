<?php
class Database
{
    public static function connect(): PDO
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $name = getenv('DB_NAME') ?: 'autoservice';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: '123456';

        if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException(
                'В PHP не включено расширение pdo_mysql. Включите его в php.ini и перезапустите PHP.'
            );
        }

        $server = new PDO(
            "mysql:host={$host};port={$port};charset=utf8mb4",
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );

        $safeName = str_replace('`', '``', $name);

        $server->exec(
            "CREATE DATABASE IF NOT EXISTS `{$safeName}`
             CHARACTER SET utf8mb4
             COLLATE utf8mb4_unicode_ci"
        );

        $pdo = new PDO(
            "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );

        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    login VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    fullname VARCHAR(255) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    email VARCHAR(255) NOT NULL,
    role ENUM('user','admin') NOT NULL DEFAULT 'user'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    service VARCHAR(100) NOT NULL,
    visit_date DATE NOT NULL,
    visit_time TIME NOT NULL,
    payment VARCHAR(100) NOT NULL,
    status ENUM('Новая','Обслуживание назначено','Завершено') NOT NULL DEFAULT 'Новая',
    review VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_requests_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_requests_user_id (user_id),
    INDEX idx_requests_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $check = $pdo->prepare('SELECT id FROM users WHERE login = ?');
        $check->execute(['Auto2027']);

        if (!$check->fetch()) {
            $insert = $pdo->prepare(
                "INSERT INTO users (login, password, fullname, phone, email, role)
                 VALUES (?, ?, ?, ?, ?, 'admin')"
            );
            $insert->execute([
                'Auto2027',
                password_hash('Demo77', PASSWORD_DEFAULT),
                'Администратор',
                '80000000000',
                'admin@autoservice.local'
            ]);
        }

        return $pdo;
    }
}