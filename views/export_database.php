<?php

require_once '../config/auth.php';
requireRole(['admin']);

function writeSqlLine($stream, string $line): void
{
    $line .= "\n";
    $length = strlen($line);
    $written = 0;

    while ($written < $length) {
        $result = fwrite($stream, substr($line, $written));
        if ($result === false || $result === 0) {
            throw new RuntimeException('Impossible d’écrire le fichier SQL.');
        }
        $written += $result;
    }
}

function quoteSqlIdentifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

$temporaryFile = fopen('php://temp/maxmemory:5242880', 'w+b');
if ($temporaryFile === false) {
    http_response_code(500);
    exit("Impossible de préparer le fichier SQL.");
}

try {
    $databaseName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($databaseName === '') {
        throw new RuntimeException('Aucune base de données sélectionnée.');
    }

    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    $quotedDatabase = quoteSqlIdentifier($databaseName);

    writeSqlLine($temporaryFile, '-- Export de la base de données');
    writeSqlLine($temporaryFile, '-- Généré le ' . date(DATE_ATOM));
    writeSqlLine($temporaryFile, 'CREATE DATABASE IF NOT EXISTS ' . $quotedDatabase . ' CHARACTER SET utf8mb4;');
    writeSqlLine($temporaryFile, 'USE ' . $quotedDatabase . ';');
    writeSqlLine($temporaryFile, 'SET NAMES utf8mb4;');
    writeSqlLine($temporaryFile, 'SET FOREIGN_KEY_CHECKS=0;');
    writeSqlLine($temporaryFile, '');

    $definitions = [];
    foreach ($tables as $table) {
        $table = (string)$table;
        $quotedTable = quoteSqlIdentifier($table);
        $createRow = $pdo->query('SHOW CREATE TABLE ' . $quotedTable)->fetch(PDO::FETCH_NUM);
        if (!isset($createRow[1]) || !is_string($createRow[1])) {
            throw new RuntimeException('Impossible de lire la structure d’une table.');
        }

        $columns = $pdo->query('SHOW FULL COLUMNS FROM ' . $quotedTable)->fetchAll();
        $definitions[] = [
            'table' => $quotedTable,
            'create' => $createRow[1],
            'columns' => $columns
        ];
        writeSqlLine($temporaryFile, $createRow[1] . ';');
        writeSqlLine($temporaryFile, '');
    }

    $pdo->beginTransaction();
    foreach ($definitions as $definition) {
        $insertColumns = [];
        $insertIndexes = [];
        foreach ($definition['columns'] as $index => $column) {
            if (strpos(strtolower((string)($column['Extra'] ?? '')), 'generated') !== false) {
                continue;
            }
            $insertColumns[] = quoteSqlIdentifier((string)$column['Field']);
            $insertIndexes[] = $index;
        }

        if (!$insertColumns) {
            continue;
        }

        $stmt = $pdo->query('SELECT * FROM ' . $definition['table']);
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $values = [];
            foreach ($insertIndexes as $index) {
                $value = $row[$index] ?? null;
                if ($value === null) {
                    $values[] = 'NULL';
                    continue;
                }

                $type = strtolower((string)($definition['columns'][$index]['Type'] ?? ''));
                if (strpos($type, 'binary') !== false || strpos($type, 'blob') !== false || strpos($type, 'bit') !== false) {
                    $values[] = '0x' . bin2hex((string)$value);
                    continue;
                }

                $quotedValue = $pdo->quote((string)$value);
                if ($quotedValue === false) {
                    throw new RuntimeException('Impossible d’encoder une valeur de la base.');
                }
                $values[] = $quotedValue;
            }

            writeSqlLine(
                $temporaryFile,
                'INSERT INTO ' . $definition['table'] . ' (' . implode(', ', $insertColumns) . ') VALUES (' . implode(', ', $values) . ');'
            );
        }
    }
    $pdo->commit();

    writeSqlLine($temporaryFile, 'SET FOREIGN_KEY_CHECKS=1;');
    $contentLength = ftell($temporaryFile);
    if ($contentLength === false) {
        throw new RuntimeException('Impossible de mesurer le fichier SQL.');
    }
    rewind($temporaryFile);
} catch (PDOException | RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fclose($temporaryFile);
    error_log($e->getMessage());
    http_response_code(500);
    exit("Impossible d’exporter la base de données.");
}

$safeDatabaseName = preg_replace('/[^A-Za-z0-9_-]/', '_', $databaseName);
header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="sauvegarde_' . $safeDatabaseName . '_' . date('Ymd_His') . '.sql"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');
header('Content-Length: ' . (string)$contentLength);
fpassthru($temporaryFile);
fclose($temporaryFile);
