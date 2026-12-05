<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../src/db.php';


function sendJson(mixed $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}


function validateProduct(mixed $input): array
{
    $errors = [];


    if (!isset($input['name']) || !is_string($input['name'])) {
        $errors['name'] = 'Name is required and must be a string.';
    } else {
        $name = trim($input['name']);
        $len = mb_strlen($name, 'UTF-8');
        if ($len < 1 || $len > 100) {
            $errors['name'] = 'Name must be between 1 and 100 characters.';
        }
    }

    
    if (!isset($input['price']) || is_bool($input['price']) || !is_numeric($input['price'])) {
        $errors['price'] = 'Price is required and must be a number.';
    } elseif ((float)$input['price'] < 0) {
        $errors['price'] = 'Price must be greater than or equal to 0.';
    }

    $stock = 0;
    if (array_key_exists('stock', $input) && $input['stock'] !== null && $input['stock'] !== '') {
        if (is_bool($input['stock']) || filter_var($input['stock'], FILTER_VALIDATE_INT) === false) {
            $errors['stock'] = 'Stock must be an integer.';
        } elseif ((int)$input['stock'] < 0) {
            $errors['stock'] = 'Stock must be greater than or equal to 0.';
        } else {
            $stock = (int)$input['stock'];
        }
    }

    if (!empty($errors)) {
        return ['valid' => false, 'errors' => $errors];
    }

    return [
        'valid' => true,
        'data' => [
            'name'  => trim($input['name']),
            'price' => (float)$input['price'],
            'stock' => $stock,
        ]
    ];
}


function formatProduct(array $row): array
{
    $row['id'] = (int)$row['id'];
    $row['price'] = (float)$row['price'];
    $row['stock'] = (int)$row['stock'];
    return $row;
}

try {
    $pdo = function_exists('getDb') ? getDb() : (function_exists('getPDO') ? getPDO() : ($pdo ?? null));
    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Database connection not initialized.');
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $idParam = $_GET['id'] ?? null;

    $id = null;
    if ($idParam !== null) {
        if (filter_var($idParam, FILTER_VALIDATE_INT) === false || (int)$idParam <= 0) {
            sendJson(['error' => 'not found'], 404);
        }
        $id = (int)$idParam;
    }

    switch ($method) {
        case 'GET':
            if ($id !== null) {
             
                $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    sendJson(['error' => 'not found'], 404);
                }

                sendJson(formatProduct($product), 200);
            } else {
                $stmt = $pdo->prepare('SELECT * FROM products ORDER BY id ASC');
                $stmt->execute();
                $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

                sendJson(array_map('formatProduct', $products), 200);
            }
            break;

        case 'POST':
            $rawBody = file_get_contents('php://input');
            $body = json_decode($rawBody, true);

            if (!is_array($body)) {
                sendJson(['error' => 'validation', 'fields' => ['body' => 'Invalid JSON payload']], 422);
            }

            $validation = validateProduct($body);
            if (!$validation['valid']) {
                sendJson(['error' => 'validation', 'fields' => $validation['errors']], 422);
            }

            $data = $validation['data'];
            $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
            $stmt->execute([
                ':name'  => $data['name'],
                ':price' => $data['price'],
                ':stock' => $data['stock'],
            ]);

            $newId = (int)$pdo->lastInsertId();

            $fetchStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
            $fetchStmt->execute([':id' => $newId]);
            $created = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            sendJson(formatProduct($created), 201);
            break;

        case 'PUT':
            if ($id === null) {
                sendJson(['error' => 'not found'], 404);
            }

            $checkStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
            $checkStmt->execute([':id' => $id]);
            $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                sendJson(['error' => 'not found'], 404);
            }

            $rawBody = file_get_contents('php://input');
            $body = json_decode($rawBody, true);

            if (!is_array($body)) {
                sendJson(['error' => 'validation', 'fields' => ['body' => 'Invalid JSON payload']], 422);
            }

            $validation = validateProduct($body);
            if (!$validation['valid']) {
                sendJson(['error' => 'validation', 'fields' => $validation['errors']], 422);
            }

            $data = $validation['data'];
            $updateStmt = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
            $updateStmt->execute([
                ':name'  => $data['name'],
                ':price' => $data['price'],
                ':stock' => $data['stock'],
                ':id'    => $id,
            ]);

            $fetchStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
            $fetchStmt->execute([':id' => $id]);
            $updated = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            sendJson(formatProduct($updated), 200);
            break;

        case 'DELETE':
            if ($id === null) {
                sendJson(['error' => 'not found'], 404);
            }

            $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $stmt->execute([':id' => $id]);

            if ($stmt->rowCount() === 0) {
                sendJson(['error' => 'not found'], 404);
            }

            sendJson(['deleted' => true], 200);
            break;

        default:
            sendJson(['error' => 'Method not allowed'], 405);
    }
} catch (Throwable $e) {
    sendJson(['error' => 'Server error'], 500);
}