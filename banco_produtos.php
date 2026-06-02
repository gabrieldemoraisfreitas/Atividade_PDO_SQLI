<?php

// ============================================================
// CONFIGURAÇÃO DA CONEXÃO PDO
// ============================================================

$host   = 'localhost';
$dbname = 'loja';
$user   = 'root';
$pass   = '';
$dsn    = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Erro de conexão: " . $e->getMessage());
}

// ============================================================
// CRIAÇÃO DA TABELA (roda apenas se não existir)
// ============================================================

$pdo->exec("
    CREATE TABLE IF NOT EXISTS produtos (
        id        INT AUTO_INCREMENT PRIMARY KEY,
        nome      VARCHAR(100)   NOT NULL,
        categoria VARCHAR(50)    NOT NULL,
        preco     DECIMAL(10,2)  NOT NULL,
        estoque   INT            NOT NULL DEFAULT 0,
        criado_em TIMESTAMP      DEFAULT CURRENT_TIMESTAMP
    )
");

// ============================================================
// CLASSE DE REPOSITÓRIO (encapsula todas as operações PDO)
// ============================================================

class ProdutoRepository
{
    public function __construct(private PDO $pdo) {}

    // SELECT todos os produtos
    public function listar(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM produtos ORDER BY id ASC');
        return $stmt->fetchAll();
    }

    // SELECT com filtros opcionais (prepared statement)
    public function buscar(string $nome = '', string $categoria = '', float $precoMin = 0): array
    {
        $sql    = 'SELECT * FROM produtos WHERE 1=1';
        $params = [];

        if ($nome !== '') {
            $sql .= ' AND nome LIKE :nome';
            $params[':nome'] = "%$nome%";
        }

        if ($categoria !== '') {
            $sql .= ' AND categoria = :categoria';
            $params[':categoria'] = $categoria;
        }

        if ($precoMin > 0) {
            $sql .= ' AND preco >= :preco_min';
            $params[':preco_min'] = $precoMin;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // SELECT por ID (fetch uma linha)
    public function buscarPorId(int $id): array|false
    {
        $stmt = $this->pdo->prepare('SELECT * FROM produtos WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // INSERT
    public function inserir(string $nome, string $categoria, float $preco, int $estoque): int
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO produtos (nome, categoria, preco, estoque)
            VALUES (:nome, :categoria, :preco, :estoque)
        ');

        $stmt->execute([
            ':nome'      => $nome,
            ':categoria' => $categoria,
            ':preco'     => $preco,
            ':estoque'   => $estoque,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    // UPDATE
    public function atualizar(int $id, string $nome, float $preco, int $estoque): bool
    {
        $stmt = $this->pdo->prepare('
            UPDATE produtos
            SET nome = :nome, preco = :preco, estoque = :estoque
            WHERE id = :id
        ');

        $stmt->execute([
            ':nome'    => $nome,
            ':preco'   => $preco,
            ':estoque' => $estoque,
            ':id'      => $id,
        ]);

        return $stmt->rowCount() > 0;
    }

    // DELETE
    public function deletar(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM produtos WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    // Produtos com estoque baixo (filtro especial)
    public function estoqueBaixo(int $limite = 3): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM produtos WHERE estoque <= :limite ORDER BY estoque ASC');
        $stmt->execute([':limite' => $limite]);
        return $stmt->fetchAll();
    }

    // Total de produtos e valor em estoque
    public function resumo(): array
    {
        $stmt = $this->pdo->query('
            SELECT
                COUNT(*)                        AS total_produtos,
                SUM(estoque)                    AS total_itens,
                SUM(preco * estoque)            AS valor_estoque,
                AVG(preco)                      AS preco_medio
            FROM produtos
        ');
        return $stmt->fetch();
    }
}

// ============================================================
// DEMONSTRAÇÃO DE USO
// ============================================================

$repo = new ProdutoRepository($pdo);

// --- Insere produtos de exemplo (apenas se a tabela estiver vazia) ---
$existentes = $repo->listar();
if (empty($existentes)) {
    $repo->inserir('Notebook Dell',       'eletronico', 3200.00, 12);
    $repo->inserir('Camiseta Algodão',    'vestuario',   49.90,   3);
    $repo->inserir('Arroz 5kg',           'alimento',    28.50,  80);
    $repo->inserir('Furadeira Bosch',     'ferramenta',  420.00,  7);
    $repo->inserir('Smartphone Samsung',  'eletronico', 1890.00,  2);
    $repo->inserir('Calça Jeans',         'vestuario',  129.90,  15);
    $repo->inserir('Azeite Extra Virgem', 'alimento',    32.00,   0);
    echo "Produtos de exemplo inseridos.\n\n";
}

// --- 1. Listar todos ---
echo "=== TODOS OS PRODUTOS ===\n";
foreach ($repo->listar() as $p) {
    printf("[%d] %-25s | %-12s | R$ %8.2f | estoque: %d\n",
        $p['id'], $p['nome'], $p['categoria'], $p['preco'], $p['estoque']);
}

// --- 2. Buscar com filtros ---
echo "\n=== ELETRÔNICOS ACIMA DE R$ 1.000 ===\n";
foreach ($repo->buscar(categoria: 'eletronico', precoMin: 1000) as $p) {
    printf("[%d] %s - R$ %.2f\n", $p['id'], $p['nome'], $p['preco']);
}

// --- 3. Buscar por ID ---
echo "\n=== PRODUTO ID 1 ===\n";
$produto = $repo->buscarPorId(1);
if ($produto) {
    print_r($produto);
}

// --- 4. Atualizar ---
echo "\n=== ATUALIZANDO PRODUTO ID 2 ===\n";
$ok = $repo->atualizar(id: 2, nome: 'Camiseta Algodão Premium', preco: 79.90, estoque: 20);
echo $ok ? "Atualizado com sucesso.\n" : "Produto não encontrado.\n";

// --- 5. Estoque baixo ---
echo "\n=== ESTOQUE BAIXO (<=3) ===\n";
foreach ($repo->estoqueBaixo(3) as $p) {
    printf("[%d] %-25s | estoque: %d\n", $p['id'], $p['nome'], $p['estoque']);
}

// --- 6. Resumo ---
echo "\n=== RESUMO ===\n";
$resumo = $repo->resumo();
printf("Total de produtos : %d\n",     $resumo['total_produtos']);
printf("Total de itens    : %d\n",     $resumo['total_itens']);
printf("Valor em estoque  : R$ %.2f\n",$resumo['valor_estoque']);
printf("Preço médio       : R$ %.2f\n",$resumo['preco_medio']);

// --- 7. Deletar ---
echo "\n=== DELETANDO PRODUTO ID 7 ===\n";
$ok = $repo->deletar(7);
echo $ok ? "Deletado com sucesso.\n" : "Produto não encontrado.\n";

echo "\nConcluído.\n";