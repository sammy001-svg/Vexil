<?php
/**
 * VEXIL - database layer (PDO)
 */

/** Shared PDO handle. */
function db()
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        DB_HOST,
        defined('DB_PORT') ? (int) DB_PORT : 3306,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, array(
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ));
        $pdo->exec("SET time_zone = '+00:00'");
    } catch (PDOException $e) {
        if (DEBUG) {
            http_response_code(500);
            exit('<h1>Database connection failed</h1><pre>' . htmlspecialchars($e->getMessage()) . '</pre>');
        }
        error_log('Vexil DB error: ' . $e->getMessage());
        http_response_code(503);
        exit('<!doctype html><meta charset="utf-8"><title>Service unavailable</title>'
            . '<div style="font:16px/1.6 system-ui,sans-serif;max-width:34rem;margin:12vh auto;padding:0 1rem;color:#16242E">'
            . '<h1 style="font-size:1.4rem">We are briefly unavailable</h1>'
            . '<p>The Vexil donor portal cannot reach its database right now. '
            . 'Please try again in a few minutes.</p></div>');
    }

    return $pdo;
}

/** Run a prepared statement and return the statement. */
function q($sql, $params = array())
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/** Fetch a single row, or null. */
function one($sql, $params = array())
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** Fetch all rows. */
function all($sql, $params = array())
{
    return q($sql, $params)->fetchAll();
}

/** Fetch a single scalar value. */
function scalar($sql, $params = array(), $default = null)
{
    $val = q($sql, $params)->fetchColumn();
    return $val === false ? $default : $val;
}

/** Insert an associative array into a table and return the new id. */
function insert($table, array $data)
{
    $cols = array_keys($data);
    $sql  = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES ('
          . implode(',', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

/** Update rows matching a simple id (or custom where) and return affected rows. */
function update_row($table, array $data, $where, array $whereParams = array())
{
    $sets = array();
    foreach (array_keys($data) as $col) {
        $sets[] = '`' . $col . '` = ?';
    }
    $sql = 'UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE ' . $where;
    return q($sql, array_merge(array_values($data), $whereParams))->rowCount();
}

/** True when the schema has been installed. */
function db_installed()
{
    try {
        scalar('SELECT 1 FROM `users` LIMIT 1');
        return true;
    } catch (Exception $e) {
        return false;
    }
}
