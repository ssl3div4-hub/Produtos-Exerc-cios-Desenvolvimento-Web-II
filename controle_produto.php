<?php

require dirname(__FILE__) . '/config.php';

iniciarSessaoSeNecessario();

function dadosPadraoFormulario()
{
    $categorias = categoriasDisponiveis();

    return array(
        'produto_id' => '',
        'descricao' => '',
        'categoria' => $categorias[0],
        'valor_compra' => '',
        'valor_venda' => '',
        'quantidade_estoque' => '',
    );
}

function produtoParaFormulario($produto)
{
    return array(
        'produto_id' => (string) $produto['id'],
        'descricao' => $produto['descricao'],
        'categoria' => $produto['categoria'],
        'valor_compra' => formatarMoeda($produto['valor_compra']),
        'valor_venda' => formatarMoeda($produto['valor_venda']),
        'quantidade_estoque' => (string) $produto['quantidade_estoque'],
    );
}

function buscarProdutoPorId($pdo, $id)
{
    $stmt = $pdo->prepare(
        'SELECT id, descricao, categoria, valor_compra, valor_venda, quantidade_estoque
         FROM produtos
         WHERE id = :id'
    );
    $stmt->execute(array('id' => $id));
    $produto = $stmt->fetch(PDO::FETCH_ASSOC);

    return $produto ? $produto : null;
}

function buscarProdutoPorDescricao($pdo, $descricao)
{
    $stmt = $pdo->prepare(
        'SELECT id, descricao, categoria, valor_compra, valor_venda, quantidade_estoque
         FROM produtos
         WHERE descricao = :descricao'
    );
    $stmt->execute(array('descricao' => $descricao));
    $produto = $stmt->fetch(PDO::FETCH_ASSOC);

    return $produto ? $produto : null;
}

function validarCadastro($dados)
{
    $erros = array();

    if ($dados['descricao'] === '') {
        $erros[] = 'Informe a descricao do produto.';
    }

    if (!in_array($dados['categoria'], categoriasDisponiveis(), true)) {
        $erros[] = 'Selecione uma categoria valida.';
    }

    $valorCompra = moedaParaBanco($dados['valor_compra']);
    $valorVenda = moedaParaBanco($dados['valor_venda']);
    $estoque = (int) $dados['quantidade_estoque'];

    if ($valorCompra <= 0) {
        $erros[] = 'O valor de compra deve ser maior que zero.';
    }

    if ($valorVenda <= 0) {
        $erros[] = 'O valor de venda deve ser maior que zero.';
    }

    if ($valorVenda < $valorCompra) {
        $erros[] = 'O valor de venda nao pode ser menor que o valor de compra.';
    }

    if ($estoque < 0) {
        $erros[] = 'A quantidade em estoque nao pode ser negativa.';
    }

    return $erros;
}

function montarFiltroBusca($busca)
{
    if ($busca === '') {
        return array(
            'sql' => '',
            'params' => array(),
        );
    }

    return array(
        'sql' => ' WHERE descricao LIKE :termo OR categoria LIKE :termo ',
        'params' => array('termo' => '%' . $busca . '%'),
    );
}

$pdo = null;
$erroBanco = null;
$mensagemLocal = null;
$busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';
$formulario = dadosPadraoFormulario();
$flash = obterFlash();
$categorias = categoriasDisponiveis();

try {
    $pdo = conectarBanco();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $acao = isset($_POST['acao']) ? $_POST['acao'] : '';
        $formulario = array(
            'produto_id' => isset($_POST['produto_id']) ? trim($_POST['produto_id']) : '',
            'descricao' => isset($_POST['descricao']) ? trim($_POST['descricao']) : '',
            'categoria' => isset($_POST['categoria']) ? trim($_POST['categoria']) : $categorias[0],
            'valor_compra' => isset($_POST['valor_compra']) ? trim($_POST['valor_compra']) : '',
            'valor_venda' => isset($_POST['valor_venda']) ? trim($_POST['valor_venda']) : '',
            'quantidade_estoque' => isset($_POST['quantidade_estoque']) ? trim($_POST['quantidade_estoque']) : '',
        );

        if ($acao === 'cadastrar') {
            $erros = validarCadastro($formulario);

            if (empty($erros)) {
                try {
                    $stmt = $pdo->prepare(
                        'INSERT INTO produtos (descricao, categoria, valor_compra, valor_venda, quantidade_estoque)
                         VALUES (:descricao, :categoria, :valor_compra, :valor_venda, :quantidade_estoque)'
                    );
                    $stmt->execute(array(
                        'descricao' => $formulario['descricao'],
                        'categoria' => $formulario['categoria'],
                        'valor_compra' => moedaParaBanco($formulario['valor_compra']),
                        'valor_venda' => moedaParaBanco($formulario['valor_venda']),
                        'quantidade_estoque' => (int) $formulario['quantidade_estoque'],
                    ));

                    redirecionarComFlash('sucesso', 'Produto cadastrado com sucesso.');
                } catch (PDOException $exception) {
                    if ((int) $exception->getCode() === 23000) {
                        $mensagemLocal = array('tipo' => 'erro', 'mensagem' => 'Ja existe um produto cadastrado com essa descricao.');
                    } else {
                        throw $exception;
                    }
                }
            } else {
                $mensagemLocal = array('tipo' => 'erro', 'mensagem' => implode(' ', $erros));
            }
        }

        if ($acao === 'vender') {
            $quantidadeVenda = (int) $formulario['quantidade_estoque'];

            if ($quantidadeVenda <= 0) {
                $mensagemLocal = array('tipo' => 'erro', 'mensagem' => 'Informe uma quantidade valida para a venda.');
            } else {
                $produto = null;

                if ((int) $formulario['produto_id'] > 0) {
                    $produto = buscarProdutoPorId($pdo, (int) $formulario['produto_id']);
                }

                if ($produto === null && $formulario['descricao'] !== '') {
                    $produto = buscarProdutoPorDescricao($pdo, $formulario['descricao']);
                }

                if ($produto === null) {
                    $mensagemLocal = array('tipo' => 'erro', 'mensagem' => 'Selecione um produto do inventario ou informe a descricao exata cadastrada.');
                } else {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare(
                        'SELECT id, descricao, categoria, valor_compra, valor_venda, quantidade_estoque
                         FROM produtos
                         WHERE id = :id
                         FOR UPDATE'
                    );
                    $stmt->execute(array('id' => $produto['id']));
                    $produtoTravado = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$produtoTravado) {
                        $pdo->rollBack();
                        $mensagemLocal = array('tipo' => 'erro', 'mensagem' => 'Produto nao encontrado para venda.');
                    } elseif ((int) $produtoTravado['quantidade_estoque'] < $quantidadeVenda) {
                        $pdo->rollBack();
                        $mensagemLocal = array('tipo' => 'erro', 'mensagem' => 'Estoque insuficiente para concluir a venda.');
                        $formulario = produtoParaFormulario($produtoTravado);
                        $formulario['quantidade_estoque'] = (string) $quantidadeVenda;
                    } else {
                        $novoEstoque = (int) $produtoTravado['quantidade_estoque'] - $quantidadeVenda;

                        $stmtAtualiza = $pdo->prepare(
                            'UPDATE produtos
                             SET quantidade_estoque = :quantidade_estoque
                             WHERE id = :id'
                        );
                        $stmtAtualiza->execute(array(
                            'quantidade_estoque' => $novoEstoque,
                            'id' => $produtoTravado['id'],
                        ));

                        $stmtVenda = $pdo->prepare(
                            'INSERT INTO vendas (produto_id, quantidade, valor_unitario, valor_total)
                             VALUES (:produto_id, :quantidade, :valor_unitario, :valor_total)'
                        );
                        $valorUnitario = (float) $produtoTravado['valor_venda'];
                        $stmtVenda->execute(array(
                            'produto_id' => $produtoTravado['id'],
                            'quantidade' => $quantidadeVenda,
                            'valor_unitario' => $valorUnitario,
                            'valor_total' => $valorUnitario * $quantidadeVenda,
                        ));

                        $pdo->commit();
                        redirecionarComFlash('sucesso', 'Venda registrada com sucesso e estoque atualizado.', array(
                            'editar' => $produtoTravado['id'],
                        ));
                    }
                }
            }
        }

        if ($acao === 'excluir') {
            $produtoId = isset($_POST['id']) ? (int) $_POST['id'] : 0;
            $buscaPosExclusao = isset($_POST['busca']) ? trim($_POST['busca']) : '';

            if ($produtoId <= 0) {
                $mensagemLocal = array('tipo' => 'erro', 'mensagem' => 'Produto invalido para exclusao.');
            } else {
                $stmt = $pdo->prepare('DELETE FROM produtos WHERE id = :id');
                $stmt->execute(array('id' => $produtoId));

                $parametros = $buscaPosExclusao !== '' ? array('busca' => $buscaPosExclusao) : array();
                redirecionarComFlash('sucesso', 'Produto removido com sucesso.', $parametros);
            }
        }
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['editar']) && ctype_digit((string) $_GET['editar'])) {
        $produtoSelecionado = buscarProdutoPorId($pdo, (int) $_GET['editar']);

        if ($produtoSelecionado !== null) {
            $formulario = produtoParaFormulario($produtoSelecionado);
        }
    }
} catch (PDOException $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $erroBanco = $exception->getMessage();
}

$produtos = array();

if ($pdo instanceof PDO && $erroBanco === null) {
    $filtro = montarFiltroBusca($busca);
    $sql = 'SELECT id, descricao, categoria, valor_compra, valor_venda, quantidade_estoque,
                   (valor_venda - valor_compra) AS lucro_unitario
            FROM produtos'
        . $filtro['sql']
        . 'ORDER BY descricao ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($filtro['params']);
    $produtos = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$mensagem = $mensagemLocal !== null ? $mensagemLocal : $flash;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Controle de Produtos</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="page">
        <section class="panel">
            <header class="section-header">
                <div class="title-wrap">
                    <span class="title-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M4 3h11l5 5v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V3Z"></path>
                            <path d="M14 3v5h5"></path>
                            <path d="M8 12h8"></path>
                            <path d="M8 16h8"></path>
                        </svg>
                    </span>
                    <h1>Cadastro de Produto</h1>
                </div>
            </header>

            <?php if ($mensagem !== null): ?>
                <div class="alert alert-<?php echo escapar($mensagem['tipo']); ?>">
                    <?php echo escapar($mensagem['mensagem']); ?>
                </div>
            <?php endif; ?>

            <?php if ($erroBanco !== null): ?>
                <div class="alert alert-erro">
                    Nao foi possivel acessar o banco de dados. Confira as credenciais em <strong>config.php</strong> e importe o script <strong>database.sql</strong>.
                    <span class="db-error"><?php echo escapar($erroBanco); ?></span>
                </div>
            <?php endif; ?>

            <form method="post" class="product-form">
                <input type="hidden" name="produto_id" value="<?php echo escapar($formulario['produto_id']); ?>">

                <div class="form-grid">
                    <label class="field field-description">
                        <span>Descricao</span>
                        <input type="text" name="descricao" maxlength="120" value="<?php echo escapar($formulario['descricao']); ?>">
                    </label>

                    <label class="field field-category">
                        <span>Categoria</span>
                        <select name="categoria">
                            <?php foreach ($categorias as $categoria): ?>
                                <option value="<?php echo escapar($categoria); ?>" <?php echo $formulario['categoria'] === $categoria ? 'selected' : ''; ?>>
                                    <?php echo escapar($categoria); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="field field-value">
                        <span>Valor Compra (R$)</span>
                        <input type="text" name="valor_compra" class="currency" inputmode="numeric" value="<?php echo escapar($formulario['valor_compra']); ?>">
                    </label>

                    <label class="field field-value">
                        <span>Valor Venda (R$)</span>
                        <input type="text" name="valor_venda" class="currency" inputmode="numeric" value="<?php echo escapar($formulario['valor_venda']); ?>">
                    </label>

                    <label class="field field-stock">
                        <span>Qtd. Estoque</span>
                        <input type="number" name="quantidade_estoque" min="0" step="1" value="<?php echo escapar($formulario['quantidade_estoque']); ?>" required>
                    </label>
                </div>

                <div class="button-row">
                    <button type="submit" name="acao" value="cadastrar" class="primary-button">
                        Cadastrar Produto
                    </button>
                    <button type="submit" name="acao" value="vender" class="primary-button">
                        Vender Produto
                    </button>
                </div>
            </form>

            <div class="inventory-header">
                <div class="title-wrap">
                    <span class="title-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M7 4h10v4h3v12H4V8h3V4Z"></path>
                            <path d="M9 4h6"></path>
                            <path d="M8 11h8"></path>
                            <path d="M8 15h6"></path>
                        </svg>
                    </span>
                    <h2>Inventario</h2>
                </div>

                <form method="get" class="search-form">
                    <input type="text" name="busca" value="<?php echo escapar($busca); ?>" placeholder="pesquisar por descricao ou categoria">
                    <button type="submit" class="search-button" aria-label="Pesquisar">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <circle cx="11" cy="11" r="7"></circle>
                            <path d="M20 20l-4.2-4.2"></path>
                        </svg>
                    </button>
                </form>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Descricao</th>
                            <th>Categoria</th>
                            <th>Venda</th>
                            <th>Lucro Unit.</th>
                            <th>Estoque</th>
                            <th>Acoes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($produtos)): ?>
                            <tr>
                                <td colspan="6" class="empty-state">Nenhum produto encontrado.</td>
                            </tr>
                        <?php endif; ?>

                        <?php foreach ($produtos as $produto): ?>
                            <tr class="inventory-row" data-edit-url="?editar=<?php echo (int) $produto['id']; ?><?php echo $busca !== '' ? '&amp;busca=' . urlencode($busca) : ''; ?>">
                                <td>
                                    <a href="?editar=<?php echo (int) $produto['id']; ?><?php echo $busca !== '' ? '&amp;busca=' . urlencode($busca) : ''; ?>" class="row-link">
                                        <?php echo escapar($produto['descricao']); ?>
                                    </a>
                                </td>
                                <td><?php echo escapar($produto['categoria']); ?></td>
                                <td><?php echo escapar(formatarMoeda($produto['valor_venda'])); ?></td>
                                <td><?php echo escapar(formatarMoeda($produto['lucro_unitario'])); ?></td>
                                <td><?php echo (int) $produto['quantidade_estoque']; ?></td>
                                <td class="actions-cell">
                                    <form method="post" class="delete-form">
                                        <input type="hidden" name="id" value="<?php echo (int) $produto['id']; ?>">
                                        <input type="hidden" name="busca" value="<?php echo escapar($busca); ?>">
                                        <button type="submit" name="acao" value="excluir" class="delete-button" aria-label="Excluir produto">
                                            <svg viewBox="0 0 24 24" focusable="false">
                                                <path d="M7 7l10 10"></path>
                                                <path d="M17 7L7 17"></path>
                                            </svg>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script>
        const currencyInputs = document.querySelectorAll('.currency');

        function formatCurrencyValue(value) {
            const digits = value.replace(/\D/g, '');

            if (!digits) {
                return '';
            }

            const numericValue = Number(digits) / 100;

            return numericValue.toLocaleString('pt-BR', {
                style: 'currency',
                currency: 'BRL'
            });
        }

        currencyInputs.forEach(function (input) {
            input.addEventListener('input', function (event) {
                event.target.value = formatCurrencyValue(event.target.value);
            });

            if (input.value && input.value.indexOf('R$') === -1) {
                input.value = formatCurrencyValue(input.value);
            }
        });

        document.querySelectorAll('.inventory-row').forEach(function (row) {
            row.addEventListener('click', function (event) {
                if (event.target.closest('a, button, form')) {
                    return;
                }

                window.location.href = row.dataset.editUrl;
            });
        });

        document.querySelectorAll('.delete-form').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                var confirmed = window.confirm('Deseja realmente excluir este produto?');

                if (!confirmed) {
                    event.preventDefault();
                }
            });
        });
    </script>
</body>
</html>
