CREATE DATABASE IF NOT EXISTS controle_produtos
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE controle_produtos;

CREATE TABLE IF NOT EXISTS produtos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    descricao VARCHAR(120) NOT NULL,
    categoria VARCHAR(50) NOT NULL,
    valor_compra DECIMAL(10,2) NOT NULL,
    valor_venda DECIMAL(10,2) NOT NULL,
    quantidade_estoque INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_produtos_descricao (descricao)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vendas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    produto_id INT UNSIGNED NOT NULL,
    quantidade INT NOT NULL,
    valor_unitario DECIMAL(10,2) NOT NULL,
    valor_total DECIMAL(10,2) NOT NULL,
    data_venda TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_vendas_produto_id (produto_id),
    CONSTRAINT fk_vendas_produtos
        FOREIGN KEY (produto_id) REFERENCES produtos (id)
        ON DELETE CASCADE
) ENGINE=InnoDB;
