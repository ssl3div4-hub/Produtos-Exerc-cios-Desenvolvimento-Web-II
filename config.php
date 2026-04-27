<?php

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'controle_produtos');
define('DB_USER', 'root');
define('DB_PASS', '');

function categoriasDisponiveis()
{
    return array(
        'Informatica',
        'Eletronicos',
        'Moveis',
        'Papelaria',
        'Livros',
        'Games',
        'Utilidades',
    );
}

function conectarBanco()
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_NAME);
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    if (defined('PDO::ATTR_DEFAULT_FETCH_MODE')) {
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    return $pdo;
}

function escapar($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function moedaParaBanco($valor)
{
    $normalizado = preg_replace('/[^0-9,.-]/', '', $valor);

    if ($normalizado === null || $normalizado === '') {
        return 0.0;
    }

    if (strpos($normalizado, '.') !== false && strpos($normalizado, ',') !== false) {
        $normalizado = str_replace('.', '', $normalizado);
    }

    $normalizado = str_replace(',', '.', $normalizado);

    return round((float) $normalizado, 2);
}

function formatarMoeda($valor)
{
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

function iniciarSessaoSeNecessario()
{
    if (session_id() === '') {
        session_start();
    }
}

function definirFlash($tipo, $mensagem)
{
    iniciarSessaoSeNecessario();

    $_SESSION['flash'] = array(
        'tipo' => $tipo,
        'mensagem' => $mensagem,
    );
}

function obterFlash()
{
    iniciarSessaoSeNecessario();

    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function redirecionarComFlash($tipo, $mensagem, $parametros = array())
{
    definirFlash($tipo, $mensagem);

    $destino = 'controle_produto.php';

    if (!empty($parametros)) {
        $destino .= '?' . http_build_query($parametros);
    }

    header('Location: ' . $destino);
    exit;
}
