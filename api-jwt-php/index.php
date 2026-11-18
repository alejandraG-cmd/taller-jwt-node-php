<?php
require __DIR__ . '/vendor/autoload.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

define('SECRET_KEY', getenv('JWT_SECRET') ?: 'mi_clave_secreta_ultrasegura_php');
$data_file = __DIR__ . '/data.json';

function leerDatos(string $file): array {
    if (!file_exists($file)) {
        return [];
    }
    $contenido = file_get_contents($file);
    $datos = json_decode($contenido, true);
    return is_array($datos) ? $datos : [];
}

function escribirDatos(string $file, array $data): void {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function enviarRespuesta(int $status_code, array $data): void {
    http_response_code($status_code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

function obtenerHeaderAutorizacion(): string {
    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'authorization') {
                return trim($value);
            }
        }
    }
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        return trim($_SERVER['HTTP_AUTHORIZATION']);
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    }
    return '';
}

$request_uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
$method = $_SERVER['REQUEST_METHOD'];

// LOGIN -> Genera el JWT
if ($method === 'POST' && preg_match('#(/index\.php)?/login/?$#', $request_uri)) {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        enviarRespuesta(400, [
            "success" => false,
            "status" => 400,
            "error" => "Bad Request",
            "message" => "El cuerpo JSON de la petición es inválido"
        ]);
    }

    $username = $input['username'] ?? '';
    $password = $input['password'] ?? '';

    if ($username === 'admin' && $password === '123456') {
        $issuedAt = time();
        $payload = [
            'iat' => $issuedAt,
            'exp' => $issuedAt + 3600,
            'data' => [
                'userId' => 1,
                'username' => 'admin',
                'role' => 'administrador'
            ]
        ];

        $jwt = JWT::encode($payload, SECRET_KEY, 'HS256');

        enviarRespuesta(200, [
            "success" => true,
            "status" => 200,
            "message" => "Autenticación exitosa. Token generado.",
            "token" => $jwt
        ]);
    }

    enviarRespuesta(401, [
        "success" => false,
        "status" => 401,
        "error" => "Unauthorized",
        "message" => "Credenciales inválidas. Usa username: admin / password: 123456"
    ]);
}

// VERIFICACIÓN DE JWT
$authHeader = obtenerHeaderAutorizacion();

if ($authHeader === '') {
    enviarRespuesta(401, [
        "success" => false,
        "status" => 401,
        "error" => "Unauthorized",
        "message" => "Cabecera de autorización (Authorization) faltante"
    ]);
}

if (!preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $tokenMatches)) {
    enviarRespuesta(401, [
        "success" => false,
        "status" => 401,
        "error" => "Unauthorized",
        "message" => "Formato de token inválido. Use: Bearer <token>"
    ]);
}

$jwt = $tokenMatches[1];

try {
    $decoded = JWT::decode($jwt, new Key(SECRET_KEY, 'HS256'));
    $usuarioActual = $decoded->data;
} catch (Exception $e) {
    enviarRespuesta(401, [
        "success" => false,
        "status" => 401,
        "error" => "Unauthorized",
        "message" => "Token inválido o expirado",
        "detalle" => $e->getMessage()
    ]);
}

// ROUTING CRUD /tareas
if (preg_match('#(/index\.php)?/tareas(?:/([0-9]+))?/?$#', $request_uri, $matches)) {
    $id = isset($matches[2]) && $matches[2] !== '' ? intval($matches[2]) : null;
    $tareas = leerDatos($data_file);

    switch ($method) {
        case 'GET':
            enviarRespuesta(200, [
                "success" => true,
                "status" => 200,
                "mensaje" => "Acceso concedido para usuario: {$usuarioActual->username}",
                "total" => count($tareas),
                "data" => $tareas
            ]);
            break;

        case 'POST':
            $input = json_decode(file_get_contents('php://input'), true);
            $titulo = is_array($input) ? trim((string)($input['titulo'] ?? '')) : '';

            if ($titulo === '') {
                enviarRespuesta(400, [
                    "success" => false,
                    "status" => 400,
                    "error" => "Bad Request",
                    "message" => "El campo 'titulo' es obligatorio"
                ]);
            }

            $nuevoId = count($tareas) > 0 ? max(array_column($tareas, 'id')) + 1 : 1;
            $nuevaTarea = [
                "id" => $nuevoId,
                "titulo" => $titulo,
                "completado" => false
            ];

            $tareas[] = $nuevaTarea;
            escribirDatos($data_file, $tareas);

            enviarRespuesta(201, [
                "success" => true,
                "status" => 201,
                "message" => "Tarea creada con éxito",
                "data" => $nuevaTarea
            ]);
            break;

        case 'PUT':
            if (!$id) {
                enviarRespuesta(400, [
                    "success" => false,
                    "status" => 400,
                    "error" => "Bad Request",
                    "message" => "Se requiere ID de la tarea"
                ]);
            }

            $input = json_decode(file_get_contents('php://input'), true);
            if (!is_array($input)) {
                enviarRespuesta(400, [
                    "success" => false,
                    "status" => 400,
                    "error" => "Bad Request",
                    "message" => "El cuerpo JSON de la petición es inválido"
                ]);
            }

            $encontrado = false;
            $tareaActualizada = null;

            foreach ($tareas as &$tarea) {
                if ($tarea['id'] === $id) {
                    if (array_key_exists('titulo', $input)) {
                        $tituloLimpio = trim((string)$input['titulo']);
                        if ($tituloLimpio === '') {
                            enviarRespuesta(400, [
                                "success" => false,
                                "status" => 400,
                                "error" => "Bad Request",
                                "message" => "El campo 'titulo' no puede estar vacío"
                            ]);
                        }
                        $tarea['titulo'] = $tituloLimpio;
                    }
                    if (array_key_exists('completado', $input)) {
                        $tarea['completado'] = filter_var($input['completado'], FILTER_VALIDATE_BOOLEAN);
                    }
                    $encontrado = true;
                    $tareaActualizada = $tarea;
                    break;
                }
            }
            unset($tarea);

            if (!$encontrado) {
                enviarRespuesta(404, [
                    "success" => false,
                    "status" => 404,
                    "error" => "Not Found",
                    "message" => "No se encontró la tarea con ID {$id}"
                ]);
            }

            escribirDatos($data_file, $tareas);
            enviarRespuesta(200, [
                "success" => true,
                "status" => 200,
                "message" => "Tarea actualizada correctamente",
                "data" => $tareaActualizada
            ]);
            break;

        case 'DELETE':
            if (!$id) {
                enviarRespuesta(400, [
                    "success" => false,
                    "status" => 400,
                    "error" => "Bad Request",
                    "message" => "Se requiere ID de la tarea"
                ]);
            }

            $encontradoIndex = -1;
            foreach ($tareas as $index => $tarea) {
                if ($tarea['id'] === $id) {
                    $encontradoIndex = $index;
                    break;
                }
            }

            if ($encontradoIndex === -1) {
                enviarRespuesta(404, [
                    "success" => false,
                    "status" => 404,
                    "error" => "Not Found",
                    "message" => "No se encontró la tarea con ID {$id}"
                ]);
            }

            $tareaEliminada = array_splice($tareas, $encontradoIndex, 1);
            escribirDatos($data_file, $tareas);

            enviarRespuesta(200, [
                "success" => true,
                "status" => 200,
                "message" => "Tarea eliminada con éxito",
                "data" => $tareaEliminada[0]
            ]);
            break;

        default:
            enviarRespuesta(405, [
                "success" => false,
                "status" => 405,
                "error" => "Method Not Allowed",
                "message" => "Método HTTP no soportado"
            ]);
            break;
    }
} else {
    enviarRespuesta(404, [
        "success" => false,
        "status" => 404,
        "error" => "Not Found",
        "message" => "Ruta no encontrada"
    ]);
}
