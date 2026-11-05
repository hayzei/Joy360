<?php
/* =====================================================================
   AGENDA DE NEGÓCIOS — conexão com o banco de dados e criação das tabelas
   Não precisa editar este arquivo.
   ===================================================================== */

if (!defined('AGENDA')) { http_response_code(403); exit; }
require __DIR__ . '/config.php';
date_default_timezone_set(isset($CONFIG['fuso']) ? $CONFIG['fuso'] : 'America/Sao_Paulo');

function db()
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo) return $pdo;
    $opcoes = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if ($CONFIG['banco'] === 'sqlite') {
        $arquivo = $CONFIG['sqlite_arquivo'];
        $pasta = dirname($arquivo);
        if (!is_dir($pasta)) @mkdir($pasta, 0750, true);
        $pdo = new PDO('sqlite:' . $arquivo, null, null, $opcoes);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    } else {
        $m = $CONFIG['mysql'];
        $dsn = 'mysql:host=' . $m['servidor'] . ';port=' . (int)$m['porta'] . ';dbname=' . $m['nome'] . ';charset=utf8mb4';
        $opcoes[PDO::ATTR_EMULATE_PREPARES] = false;
        $pdo = new PDO($dsn, $m['usuario'], $m['senha'], $opcoes);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function eh_mysql()
{
    global $CONFIG;
    return $CONFIG['banco'] !== 'sqlite';
}

function agora()
{
    return date('Y-m-d H:i:s');
}

function tabelas_existem()
{
    try {
        db()->query('SELECT 1 FROM perfis LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function criar_tabelas()
{
    $pdo = db();
    if (eh_mysql()) {
        $fim = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec('CREATE TABLE IF NOT EXISTS perfis (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nome VARCHAR(150) NOT NULL DEFAULT \'\',
            email VARCHAR(190) NOT NULL,
            senha_hash VARCHAR(255) NOT NULL,
            nivel VARCHAR(20) NOT NULL DEFAULT \'consultor\',
            superior_id INT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            trocar_senha TINYINT(1) NOT NULL DEFAULT 1,
            loja_id INT NULL,
            codigo VARCHAR(20) NULL,
            criado_em DATETIME NOT NULL,
            UNIQUE KEY perfis_email (email),
            KEY perfis_superior (superior_id)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS acionamentos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cpf CHAR(11) NOT NULL,
            nome_cliente VARCHAR(150) NULL,
            telefone VARCHAR(30) NULL,
            data_contato DATE NOT NULL,
            resultado VARCHAR(20) NOT NULL,
            canal VARCHAR(20) NULL,
            proximo_contato DATE NULL,
            observacao TEXT NULL,
            ade VARCHAR(30) NULL,
            valor DECIMAL(14,2) NULL,
            fase_importada INT NULL,
            peso_fase INT NULL,
            perdido INT NULL,
            consultor_id INT NOT NULL,
            criado_em DATETIME NOT NULL,
            atualizado_em DATETIME NOT NULL,
            atualizado_por INT NULL,
            KEY acion_cpf (cpf, data_contato, id),
            KEY acion_consultor (consultor_id),
            KEY acion_data (data_contato),
            KEY acion_proximo (proximo_contato),
            KEY acion_ade (ade)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS historico (
            id INT AUTO_INCREMENT PRIMARY KEY,
            acionamento_id INT NOT NULL,
            acao VARCHAR(10) NOT NULL,
            dados_antigos MEDIUMTEXT NULL,
            dados_novos MEDIUMTEXT NULL,
            usuario_id INT NULL,
            em DATETIME NOT NULL,
            KEY hist_acion (acionamento_id)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS transferencias (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cpf CHAR(11) NOT NULL,
            nome_cliente VARCHAR(150) NULL,
            de_id INT NOT NULL,
            para_id INT NOT NULL,
            feito_por INT NOT NULL,
            motivo VARCHAR(300) NOT NULL,
            registros INT NOT NULL,
            em DATETIME NOT NULL,
            KEY transf_cpf (cpf),
            KEY transf_de (de_id),
            KEY transf_para (para_id),
            KEY transf_feito (feito_por),
            KEY transf_em (em)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS refins (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cpf CHAR(11) NOT NULL,
            nome_cliente VARCHAR(150) NULL,
            telefone VARCHAR(30) NULL,
            ade VARCHAR(40) NULL,
            tipo VARCHAR(20) NULL,
            data_contrato DATE NOT NULL,
            data_refin DATE NOT NULL,
            primeira_parcela DATE NULL,
            parcelas INT NULL,
            observacao TEXT NULL,
            consultor_id INT NOT NULL,
            acionamento_id INT NULL,
            criado_por INT NOT NULL,
            criado_em DATETIME NOT NULL,
            atualizado_por INT NULL,
            atualizado_em DATETIME NOT NULL,
            KEY refin_cpf (cpf),
            KEY refin_consultor (consultor_id),
            KEY refin_contrato (data_contrato),
            KEY refin_data (data_refin)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS historico_refin (
            id INT AUTO_INCREMENT PRIMARY KEY,
            refin_id INT NOT NULL,
            acao VARCHAR(10) NOT NULL,
            dados_antigos MEDIUMTEXT NULL,
            dados_novos MEDIUMTEXT NULL,
            usuario_id INT NULL,
            em DATETIME NOT NULL,
            KEY hist_refin (refin_id)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS lojas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nome VARCHAR(150) NOT NULL,
            codigo VARCHAR(30) NULL,
            regional_id INT NULL,
            criado_em DATETIME NOT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_baldes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_acumulado (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_digitadas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_nm (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        // Seguros (FAM + MED): o painel lido da planilha Racional de metas (aba Geral produtos), enviado pelo superintendente/Master
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_seguros (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        // Número Mágico publicado para o time (aba Parcial › Número Mágico): o retrato da aba Extração › Número mágico
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_magico (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        // Reconquista: base de adesões elegíveis (vem do DNA) e os contatos feitos com cada adesão
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista (
            adesao VARCHAR(30) NOT NULL PRIMARY KEY,
            matricula VARCHAR(30) NULL,
            status VARCHAR(40) NULL,
            dt_saida DATE NULL,
            produto VARCHAR(60) NULL,
            situacao VARCHAR(40) NULL,
            franquia VARCHAR(150) NULL,
            consultor VARCHAR(100) NULL,
            dias_atraso INT NULL,
            faixa VARCHAR(40) NULL,
            saidas INT NULL,
            saldo DECIMAL(14,2) NULL,
            link VARCHAR(500) NULL,
            dt_promessa DATE NULL,
            ativo TINYINT NOT NULL DEFAULT 1,
            atualizado_em DATETIME NOT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista_contatos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            adesao VARCHAR(30) NOT NULL,
            autor_id INT NULL,
            data_contato DATE NOT NULL,
            canal VARCHAR(20) NULL,
            resultado VARCHAR(20) NOT NULL,
            proximo_contato DATE NULL,
            observacao TEXT NULL,
            criado_em DATETIME NOT NULL,
            KEY rqc_adesao (adesao)' . $fim);
        // Reconquista feita fora da base (inserção manual): cliente, protocolo e quem fez; se o CPF é de uma adesão da base, fica ligada a ela
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista_manuais (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cpf CHAR(11) NOT NULL,
            nome_cliente VARCHAR(150) NULL,
            telefone VARCHAR(30) NULL,
            data_contato DATE NOT NULL,
            protocolo VARCHAR(30) NOT NULL,
            observacao TEXT NULL,
            autor_id INT NOT NULL,
            loja_id INT NULL,
            adesao VARCHAR(30) NULL,
            de_responsavel_id INT NULL,
            criado_em DATETIME NOT NULL,
            KEY rqm_cpf (cpf),
            KEY rqm_data (data_contato),
            KEY rqm_autor (autor_id)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista_envios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            arquivo VARCHAR(150) NULL,
            linhas INT NOT NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        // Reconquista: foto de cada base enviada (para acompanhar a evolução e para voltar à base anterior ao apagar a última)
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista_historico (
            envio_id INT NOT NULL,
            adesao VARCHAR(30) NOT NULL,
            dados TEXT NOT NULL,
            KEY rqh_envio (envio_id)' . $fim);
        // Base DNA: propostas digitadas de Crédito na Conta (relatório completo do DNA), para cruzar com a Reconquista e achar o cliente
        $pdo->exec('CREATE TABLE IF NOT EXISTS dna_base (
            proposta VARCHAR(20) NOT NULL PRIMARY KEY,
            data_implantacao DATE NULL,
            cliente VARCHAR(150) NULL,
            cpf CHAR(11) NULL,
            matricula VARCHAR(30) NULL,
            produto VARCHAR(100) NULL,
            loja VARCHAR(20) NULL,
            loja_nome VARCHAR(150) NULL,
            usuario VARCHAR(100) NULL,
            situacao VARCHAR(60) NULL,
            status VARCHAR(80) NULL,
            valor DECIMAL(14,2) NULL,
            valor_aprovado DECIMAL(14,2) NULL,
            atualizado_em DATETIME NOT NULL,
            KEY dnab_cpf (cpf),
            KEY dnab_matricula (matricula),
            KEY dnab_data (data_implantacao)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS dna_base_envios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            de DATE NULL,
            ate DATE NULL,
            linhas INT NOT NULL,
            origem VARCHAR(60) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_cnc (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_desafio (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_mix (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS carteira (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cpf CHAR(11) NOT NULL,
            nome_cliente VARCHAR(150) NULL,
            telefone1 VARCHAR(30) NULL,
            telefone2 VARCHAR(30) NULL,
            telefone3 VARCHAR(30) NULL,
            criado_em DATETIME NOT NULL,
            atualizado_em DATETIME NOT NULL,
            atualizado_por INT NULL,
            UNIQUE KEY carteira_cpf (cpf)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS oportunidades (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tipo VARCHAR(20) NOT NULL,
            cpf CHAR(11) NOT NULL,
            nome_cliente VARCHAR(150) NULL,
            telefone VARCHAR(30) NULL,
            valor DECIMAL(14,2) NULL,
            motivo VARCHAR(30) NULL,
            fase INT NULL,
            observacao TEXT NULL,
            consultor_id INT NOT NULL,
            data_insercao DATE NOT NULL,
            criado_por INT NOT NULL,
            criado_em DATETIME NOT NULL,
            KEY op_cpf (cpf),
            KEY op_consultor (consultor_id),
            KEY op_data (data_insercao)' . $fim);
        // Calculadora › Contratos (25/10/2026): contratos feitos via calculadora, com status Digitado → Pago, e o histórico de alterações
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_contratos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            loja_id INT NULL,
            loja_nome VARCHAR(120) NULL,
            regional VARCHAR(60) NULL,
            origem VARCHAR(40) NULL,
            vendedor VARCHAR(120) NULL,
            nome VARCHAR(150) NULL,
            cpf CHAR(11) NULL,
            telefone VARCHAR(30) NULL,
            ade VARCHAR(40) NULL,
            produto VARCHAR(60) NULL,
            banco VARCHAR(60) NULL,
            valor_contrato DECIMAL(14,2) NULL,
            valor_calc DECIMAL(14,2) NULL,
            liquido DECIMAL(14,2) NULL,
            convenio VARCHAR(60) NULL,
            prazo INT NULL,
            status VARCHAR(12) NOT NULL DEFAULT \'digitado\',
            digitado_por VARCHAR(60) NULL,
            data_digitacao DATE NOT NULL,
            data_pagamento DATE NULL,
            observacao TEXT NULL,
            criado_por INT NOT NULL,
            criado_em DATETIME NOT NULL,
            atualizado_por INT NULL,
            atualizado_em DATETIME NULL,
            KEY cc_dig (data_digitacao),
            KEY cc_pag (data_pagamento),
            KEY cc_cpf (cpf),
            KEY cc_ade (ade)' . $fim);
        // Calculadora › Indicação (25/10/2026): clientes enviados pelas lojas para o time da Calculadora (Fera Consignado)
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_indicacoes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            de_id INT NOT NULL,
            loja_id INT NULL,
            nome VARCHAR(150) NULL,
            cpf CHAR(11) NULL,
            telefone VARCHAR(30) NULL,
            observacao TEXT NULL,
            dados TEXT NULL,
            status VARCHAR(16) NOT NULL DEFAULT \'nova\',
            responsavel_id INT NULL,
            pego_em DATETIME NULL,
            criado_em DATETIME NOT NULL,
            atualizado_em DATETIME NOT NULL,
            KEY ci_status (status),
            KEY ci_de (de_id),
            KEY ci_resp (responsavel_id),
            KEY ci_atual (atualizado_em)' . $fim);
        // documentos das indicações (guardados para sempre): o arquivo fica na pasta protegida "documentos"; aqui, os dados dele
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_ind_arquivos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            indicacao_id INT NOT NULL,
            nome VARCHAR(200) NOT NULL,
            tipo_doc VARCHAR(40) NULL,
            mime VARCHAR(60) NOT NULL,
            tamanho INT NOT NULL,
            arquivo VARCHAR(80) NOT NULL,
            sha256 CHAR(64) NOT NULL,
            enviado_por INT NOT NULL,
            criado_em DATETIME NOT NULL,
            removido_por INT NULL,
            removido_em DATETIME NULL,
            KEY cia_ind (indicacao_id)' . $fim);
        // Campanhas (26/10/2026): a Coordenadora da Qualidade publica; cada pessoa marca "Li e entendi"
        $pdo->exec('CREATE TABLE IF NOT EXISTS campanhas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titulo VARCHAR(120) NOT NULL,
            resumo VARCHAR(200) NOT NULL,
            texto TEXT NULL,
            inicio DATE NOT NULL,
            fim DATE NOT NULL,
            publico VARCHAR(10) NOT NULL DEFAULT \'todos\',
            regional VARCHAR(20) NULL,
            niveis VARCHAR(60) NULL,
            fixada TINYINT NOT NULL DEFAULT 0,
            img_arquivo VARCHAR(80) NULL,
            img_mime VARCHAR(40) NULL,
            img_w INT NULL,
            img_h INT NULL,
            pdf_arquivo VARCHAR(80) NULL,
            pdf_nome VARCHAR(200) NULL,
            pdf_tam INT NULL,
            versao INT NOT NULL DEFAULT 1,
            criado_por INT NULL,
            criado_em DATETIME NOT NULL,
            atualizado_por INT NULL,
            atualizado_em DATETIME NOT NULL,
            removido_por INT NULL,
            removido_em DATETIME NULL,
            KEY camp_datas (fim, inicio)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS campanhas_lidas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            campanha_id INT NOT NULL,
            perfil_id INT NOT NULL,
            versao INT NOT NULL DEFAULT 1,
            lido_em DATETIME NOT NULL,
            UNIQUE KEY camp_lida (campanha_id, perfil_id)' . $fim);
        // Indicação como ticket (28/10/2026): cada passo (envio, pegou, devolutiva, mensagem, mudança de status) e o que cada pessoa já leu
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_ind_eventos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            indicacao_id INT NOT NULL,
            autor_id INT NOT NULL,
            tipo VARCHAR(20) NOT NULL,
            status_de VARCHAR(16) NULL,
            status_para VARCHAR(16) NULL,
            texto TEXT NULL,
            em DATETIME NOT NULL,
            KEY cie_ind (indicacao_id)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_ind_lidas (
            indicacao_id INT NOT NULL,
            usuario_id INT NOT NULL,
            visto_em DATETIME NOT NULL,
            PRIMARY KEY (indicacao_id, usuario_id)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_ind_acessos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            arquivo_id INT NOT NULL,
            usuario_id INT NOT NULL,
            acao VARCHAR(12) NOT NULL,
            em DATETIME NOT NULL,
            KEY ciac_arq (arquivo_id)' . $fim);
        // Seguros › Produção do dia (uma linha por dia)
        $pdo->exec('CREATE TABLE IF NOT EXISTS sgp_dia (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dia DATE NOT NULL,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL,
            UNIQUE KEY sgp_dia_dia (dia)' . $fim);
        // acompanhamento de propostas (Digitadas do dia / Parcial CNC): o dia em que cada proposta foi vista paga
        $pdo->exec('CREATE TABLE IF NOT EXISTS dna_esteira (
            proposta VARCHAR(30) NOT NULL PRIMARY KEY,
            linha TEXT NOT NULL,
            digitada_em DATE NOT NULL,
            agr VARCHAR(40) NULL,
            paga_em DATE NULL,
            paga_origem VARCHAR(16) NULL,
            valor_pago DECIMAL(14,2) NULL,
            ultima_nao_paga DATETIME NULL,
            primeira_vista DATETIME NOT NULL,
            atualizada_em DATETIME NOT NULL,
            ajustada_por INT NULL,
            KEY esteira_paga (paga_em),
            KEY esteira_dig (digitada_em)' . $fim);
        // Calculadora › Contratos: resumo dos meses passados, importado das abas mensais da planilha (26/10/2026)
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_meses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            mes CHAR(7) NOT NULL,
            aba VARCHAR(100) NULL,
            dados MEDIUMTEXT NOT NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL,
            UNIQUE KEY calc_meses_mes (mes)' . $fim);
        // Calculadora › Meses (28/10/2026): situação (aberto/fechado) e configuração de cada mês, e o registro de quem iniciou, fechou e reabriu
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_periodos (
            mes CHAR(7) NOT NULL PRIMARY KEY,
            status VARCHAR(10) NOT NULL DEFAULT \'aberto\',
            config MEDIUMTEXT NULL,
            iniciado_em DATETIME NOT NULL,
            iniciado_por INT NULL,
            fechado_em DATETIME NULL,
            fechado_por INT NULL' . $fim);
        // Contratos fechados pelo DNA (28/10/2026): toda proposta paga da Base DNA, atribuída à fera pelo "Usuário Nome" do DNA
        $pdo->exec('CREATE TABLE IF NOT EXISTS fechados_dna (
            proposta VARCHAR(20) NOT NULL PRIMARY KEY,
            cpf CHAR(11) NULL,
            cliente VARCHAR(150) NULL,
            produto VARCHAR(100) NULL,
            valor DECIMAL(14,2) NULL,
            data DATE NOT NULL,
            loja_id INT NULL,
            loja_dna VARCHAR(180) NULL,
            usuario_dna VARCHAR(100) NULL,
            consultor_id INT NULL,
            origem VARCHAR(10) NOT NULL DEFAULT \'auto\',
            acionamento_id INT NULL,
            atribuido_por INT NULL,
            atribuido_em DATETIME NULL,
            sig CHAR(32) NULL,
            atualizado_em DATETIME NOT NULL,
            KEY fdna_data (data),
            KEY fdna_cons (consultor_id)' . $fim);
        // Parcial › Calculadora (28/10/2026): cada envio do coordenador é uma foto dos contratos do mês
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_calc (
            id INT AUTO_INCREMENT PRIMARY KEY,
            mes CHAR(7) NOT NULL,
            dados MEDIUMTEXT NOT NULL,
            hash CHAR(32) NOT NULL,
            n INT NOT NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL,
            KEY pcalc_mes (mes)' . $fim);
        // Novo Consig (03/11/2026): Super Contas digitadas no Novo Consig (vêm pelo favorito "★ Novo Consig") e o nome de cada CPF de digitador
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_propostas (
            ade VARCHAR(20) NOT NULL PRIMARY KEY,
            loja VARCHAR(10) NULL,
            nome_loja VARCHAR(150) NULL,
            digitador_cpf VARCHAR(11) NULL,
            digitado_em DATETIME NULL,
            cod_situacao INT NULL,
            situacao VARCHAR(40) NULL,
            atividade VARCHAR(150) NULL,
            valor DECIMAL(14,2) NULL,
            valor_bruto DECIMAL(14,2) NULL,
            pago_em DATETIME NULL,
            status_em DATETIME NULL,
            atualizado_em DATETIME NOT NULL,
            KEY ncp_dig (digitado_em),
            KEY ncp_pago (pago_em)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_digitadores (
            cpf VARCHAR(11) NOT NULL PRIMARY KEY,
            nome VARCHAR(150) NOT NULL,
            origem VARCHAR(20) NULL,
            atualizado_em DATETIME NOT NULL' . $fim);
        // Novo Consig (04/11/2026): Consignado INSS (Empréstimo + Refinanciamento) e Consignado Privado pagos, e os alertas das propostas
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_consig (
            ade VARCHAR(20) NOT NULL PRIMARY KEY,
            produto VARCHAR(10) NOT NULL,
            servico VARCHAR(60) NULL,
            loja VARCHAR(10) NULL,
            nome_loja VARCHAR(150) NULL,
            digitador_cpf VARCHAR(11) NULL,
            digitado_em DATETIME NULL,
            pago_em DATETIME NULL,
            valor DECIMAL(14,2) NULL,
            valor_bruto DECIMAL(14,2) NULL,
            atualizado_em DATETIME NOT NULL,
            KEY ncc_pago (pago_em)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_alertas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ade VARCHAR(20) NOT NULL,
            chave VARCHAR(64) NOT NULL,
            titulo VARCHAR(200) NOT NULL,
            instrucao TEXT NULL,
            prazo DATETIME NULL,
            servico VARCHAR(80) NULL,
            loja VARCHAR(10) NULL,
            nome_loja VARCHAR(150) NULL,
            digitador_cpf VARCHAR(11) NULL,
            criado_em DATETIME NULL,
            visto_em DATETIME NOT NULL,
            ativo TINYINT NOT NULL DEFAULT 1,
            resolvido_em DATETIME NULL,
            UNIQUE KEY nca_chave (chave),
            KEY nca_ativo (ativo)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_seguros (
            proposta VARCHAR(20) NOT NULL PRIMARY KEY,
            loja VARCHAR(150) NULL,
            produto VARCHAR(80) NULL,
            status VARCHAR(40) NULL,
            digitado_em DATETIME NULL,
            digitador_cpf VARCHAR(11) NULL,
            atualizado_em DATETIME NOT NULL,
            KEY ncs_dig (digitado_em)' . $fim);
        // documentos das propostas do Novo Consig (04/11/2026, antifraude): baixados pelo favorito e guardados na pasta documentos/nc
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_anexos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ade VARCHAR(20) NOT NULL,
            codigo INT NOT NULL,
            descricao VARCHAR(150) NULL,
            nome VARCHAR(200) NULL,
            mime VARCHAR(100) NOT NULL,
            tamanho INT NOT NULL,
            arquivo VARCHAR(80) NOT NULL,
            sha256 CHAR(64) NOT NULL,
            criado_em DATETIME NOT NULL,
            UNIQUE KEY nca_ade_cod (ade, codigo)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_anexos_buscas (
            ade VARCHAR(20) NOT NULL PRIMARY KEY,
            n INT NOT NULL,
            em DATETIME NOT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_anexos_acessos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            anexo_id INT NOT NULL,
            usuario_id INT NOT NULL,
            em DATETIME NOT NULL' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_alertas_lidos (
            alerta_id INT NOT NULL,
            perfil_id INT NOT NULL,
            lido_em DATETIME NOT NULL,
            PRIMARY KEY (alerta_id, perfil_id)' . $fim);
        // Reconquista › histórico do "Checar promessas (BI)" (03/11/2026): cada checagem e o que entrou, saiu ou mudou de status
        $pdo->exec('CREATE TABLE IF NOT EXISTS rq_bi_checagens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            em DATETIME NOT NULL,
            arquivo VARCHAR(150) NULL,
            mes INT NULL,
            linhas INT NULL,
            total INT NOT NULL DEFAULT 0,
            entraram INT NOT NULL DEFAULT 0,
            sairam INT NOT NULL DEFAULT 0,
            mudaram INT NOT NULL DEFAULT 0,
            por INT NULL,
            KEY rqbc_em (em)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS rq_bi_eventos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            checagem_id INT NOT NULL,
            adesao VARCHAR(30) NOT NULL,
            evento VARCHAR(10) NOT NULL,
            status VARCHAR(30) NULL,
            status_ant VARCHAR(30) NULL,
            em DATETIME NOT NULL,
            KEY rqbe_chec (checagem_id),
            KEY rqbe_ad (adesao)' . $fim);
        // Extração › meses fechados do Acumulado CNC e do Número mágico (30/10/2026): o mês que vira fica guardado aqui
        $pdo->exec('CREATE TABLE IF NOT EXISTS extr_meses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tipo VARCHAR(12) NOT NULL,
            mes CHAR(7) NOT NULL,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            atualizado_em DATETIME NULL,
            fechado_em DATETIME NOT NULL,
            fechado_por INT NULL,
            UNIQUE KEY extr_tipo_mes (tipo, mes)' . $fim);
        // Financeiro › Fechamento mensal (30/10/2026): um fechamento por mês (a planilha oficial lida no navegador, guardada como JSON)
        $pdo->exec('CREATE TABLE IF NOT EXISTS fin_fechamentos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            mes CHAR(7) NOT NULL,
            dados MEDIUMTEXT NOT NULL,
            arquivo VARCHAR(150) NULL,
            criado_em DATETIME NOT NULL,
            criado_por INT NULL,
            UNIQUE KEY fin_mes (mes)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_periodos_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            mes CHAR(7) NOT NULL,
            acao VARCHAR(20) NOT NULL,
            motivo VARCHAR(500) NULL,
            usuario_id INT NOT NULL,
            em DATETIME NOT NULL,
            KEY cpl_mes (mes)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_historico (
            id INT AUTO_INCREMENT PRIMARY KEY,
            contrato_id INT NOT NULL,
            acao VARCHAR(20) NOT NULL,
            antes TEXT NULL,
            depois TEXT NULL,
            usuario_id INT NOT NULL,
            em DATETIME NOT NULL,
            KEY ch_contrato (contrato_id)' . $fim);
        // acompanhamento de seguros: inserção manual (nome, CPF e ADE), de quem vendeu
        $pdo->exec('CREATE TABLE IF NOT EXISTS seguros (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cpf CHAR(11) NOT NULL,
            nome_cliente VARCHAR(150) NOT NULL,
            ade VARCHAR(20) NOT NULL,
            produto VARCHAR(10) NULL,
            consultor_id INT NOT NULL,
            data_insercao DATE NOT NULL,
            criado_por INT NOT NULL,
            criado_em DATETIME NOT NULL,
            status VARCHAR(12) NOT NULL DEFAULT \'pendente\',
            validado_por INT NULL,
            validado_em DATETIME NULL,
            motivo TEXT NULL,
            UNIQUE KEY sg_ade (ade),
            KEY sg_cpf (cpf),
            KEY sg_consultor (consultor_id),
            KEY sg_data (data_insercao)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS tentativas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL,
            em DATETIME NOT NULL,
            KEY tent_email (email, em)' . $fim);
        $pdo->exec('CREATE TABLE IF NOT EXISTS sistema (
            chave VARCHAR(60) NOT NULL PRIMARY KEY,
            valor TEXT NULL' . $fim);
    } else {
        $pdo->exec('CREATE TABLE IF NOT EXISTS perfis (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome TEXT NOT NULL DEFAULT \'\',
            email TEXT NOT NULL UNIQUE,
            senha_hash TEXT NOT NULL,
            nivel TEXT NOT NULL DEFAULT \'consultor\',
            superior_id INTEGER NULL,
            ativo INTEGER NOT NULL DEFAULT 1,
            trocar_senha INTEGER NOT NULL DEFAULT 1,
            loja_id INTEGER NULL,
            codigo TEXT NULL,
            criado_em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS acionamentos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cpf TEXT NOT NULL,
            nome_cliente TEXT NULL,
            telefone TEXT NULL,
            data_contato TEXT NOT NULL,
            resultado TEXT NOT NULL,
            canal TEXT NULL,
            proximo_contato TEXT NULL,
            observacao TEXT NULL,
            ade TEXT NULL,
            valor REAL NULL,
            fase_importada INTEGER NULL,
            peso_fase INTEGER NULL,
            perdido INTEGER NULL,
            consultor_id INTEGER NOT NULL,
            criado_em TEXT NOT NULL,
            atualizado_em TEXT NOT NULL,
            atualizado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS historico (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            acionamento_id INTEGER NOT NULL,
            acao TEXT NOT NULL,
            dados_antigos TEXT NULL,
            dados_novos TEXT NULL,
            usuario_id INTEGER NULL,
            em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS transferencias (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cpf TEXT NOT NULL,
            nome_cliente TEXT NULL,
            de_id INTEGER NOT NULL,
            para_id INTEGER NOT NULL,
            feito_por INTEGER NOT NULL,
            motivo TEXT NOT NULL,
            registros INTEGER NOT NULL,
            em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS refins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cpf TEXT NOT NULL,
            nome_cliente TEXT NULL,
            telefone TEXT NULL,
            ade TEXT NULL,
            tipo TEXT NULL,
            data_contrato TEXT NOT NULL,
            data_refin TEXT NOT NULL,
            primeira_parcela TEXT NULL,
            parcelas INTEGER NULL,
            observacao TEXT NULL,
            consultor_id INTEGER NOT NULL,
            acionamento_id INTEGER NULL,
            criado_por INTEGER NOT NULL,
            criado_em TEXT NOT NULL,
            atualizado_por INTEGER NULL,
            atualizado_em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS historico_refin (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            refin_id INTEGER NOT NULL,
            acao TEXT NOT NULL,
            dados_antigos TEXT NULL,
            dados_novos TEXT NULL,
            usuario_id INTEGER NULL,
            em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS lojas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome TEXT NOT NULL,
            codigo TEXT NULL,
            regional_id INTEGER NULL,
            criado_em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_baldes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dados TEXT NOT NULL,
            arquivo TEXT NULL,
            criado_em TEXT NOT NULL,
            criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_acumulado (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dados TEXT NOT NULL,
            arquivo TEXT NULL,
            criado_em TEXT NOT NULL,
            criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_digitadas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dados TEXT NOT NULL,
            arquivo TEXT NULL,
            criado_em TEXT NOT NULL,
            criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_nm (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dados TEXT NOT NULL,
            arquivo TEXT NULL,
            criado_em TEXT NOT NULL,
            criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_seguros (id INTEGER PRIMARY KEY AUTOINCREMENT, dados TEXT NOT NULL, arquivo TEXT NULL, criado_em TEXT NOT NULL, criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_magico (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dados TEXT NOT NULL,
            arquivo TEXT NULL,
            criado_em TEXT NOT NULL,
            criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista (
            adesao TEXT NOT NULL PRIMARY KEY,
            matricula TEXT NULL, status TEXT NULL, dt_saida TEXT NULL, produto TEXT NULL, situacao TEXT NULL, franquia TEXT NULL, consultor TEXT NULL,
            dias_atraso INTEGER NULL, faixa TEXT NULL, saidas INTEGER NULL, saldo REAL NULL, link TEXT NULL, dt_promessa TEXT NULL,
            ativo INTEGER NOT NULL DEFAULT 1, atualizado_em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista_contatos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            adesao TEXT NOT NULL, autor_id INTEGER NULL, data_contato TEXT NOT NULL, canal TEXT NULL, resultado TEXT NOT NULL,
            proximo_contato TEXT NULL, observacao TEXT NULL, criado_em TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS rqc_adesao ON reconquista_contatos (adesao)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista_manuais (
            id INTEGER PRIMARY KEY AUTOINCREMENT, cpf TEXT NOT NULL, nome_cliente TEXT NULL, telefone TEXT NULL, data_contato TEXT NOT NULL,
            protocolo TEXT NOT NULL, observacao TEXT NULL, autor_id INTEGER NOT NULL, loja_id INTEGER NULL, adesao TEXT NULL, de_responsavel_id INTEGER NULL, criado_em TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS rqm_cpf ON reconquista_manuais (cpf)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista_envios (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            arquivo TEXT NULL, linhas INTEGER NOT NULL, criado_em TEXT NOT NULL, criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS reconquista_historico (envio_id INTEGER NOT NULL, adesao TEXT NOT NULL, dados TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS rqh_envio ON reconquista_historico (envio_id)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS dna_base (
            proposta TEXT NOT NULL PRIMARY KEY, data_implantacao TEXT NULL, cliente TEXT NULL, cpf TEXT NULL, matricula TEXT NULL, produto TEXT NULL,
            loja TEXT NULL, loja_nome TEXT NULL, usuario TEXT NULL, situacao TEXT NULL, status TEXT NULL, valor REAL NULL, valor_aprovado REAL NULL, atualizado_em TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS dnab_cpf ON dna_base (cpf)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS dnab_matricula ON dna_base (matricula)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS dnab_data ON dna_base (data_implantacao)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS dna_base_envios (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            de TEXT NULL, ate TEXT NULL, linhas INTEGER NOT NULL, origem TEXT NULL, criado_em TEXT NOT NULL, criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_cnc (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dados TEXT NOT NULL,
            arquivo TEXT NULL,
            criado_em TEXT NOT NULL,
            criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_desafio (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dados TEXT NOT NULL,
            arquivo TEXT NULL,
            criado_em TEXT NOT NULL,
            criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_mix (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dados TEXT NOT NULL,
            arquivo TEXT NULL,
            criado_em TEXT NOT NULL,
            criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS carteira (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cpf TEXT NOT NULL UNIQUE,
            nome_cliente TEXT NULL,
            telefone1 TEXT NULL,
            telefone2 TEXT NULL,
            telefone3 TEXT NULL,
            criado_em TEXT NOT NULL,
            atualizado_em TEXT NOT NULL,
            atualizado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS oportunidades (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tipo TEXT NOT NULL,
            cpf TEXT NOT NULL,
            nome_cliente TEXT NULL,
            telefone TEXT NULL,
            valor REAL NULL,
            motivo TEXT NULL,
            fase INTEGER NULL,
            observacao TEXT NULL,
            consultor_id INTEGER NOT NULL,
            data_insercao TEXT NOT NULL,
            criado_por INTEGER NOT NULL,
            criado_em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS seguros (
            id INTEGER PRIMARY KEY AUTOINCREMENT, cpf TEXT NOT NULL, nome_cliente TEXT NOT NULL, ade TEXT NOT NULL UNIQUE, produto TEXT NULL,
            consultor_id INTEGER NOT NULL, data_insercao TEXT NOT NULL, criado_por INTEGER NOT NULL, criado_em TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT \'pendente\', validado_por INTEGER NULL, validado_em TEXT NULL, motivo TEXT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_contratos (
            id INTEGER PRIMARY KEY AUTOINCREMENT, loja_id INTEGER NULL, loja_nome TEXT NULL, regional TEXT NULL, origem TEXT NULL, vendedor TEXT NULL,
            nome TEXT NULL, cpf TEXT NULL, telefone TEXT NULL, ade TEXT NULL, produto TEXT NULL, banco TEXT NULL, valor_contrato REAL NULL, valor_calc REAL NULL,
            liquido REAL NULL, convenio TEXT NULL, prazo INTEGER NULL, status TEXT NOT NULL DEFAULT \'digitado\', digitado_por TEXT NULL,
            data_digitacao TEXT NOT NULL, data_pagamento TEXT NULL, observacao TEXT NULL, criado_por INTEGER NOT NULL, criado_em TEXT NOT NULL,
            atualizado_por INTEGER NULL, atualizado_em TEXT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS cc_dig ON calc_contratos (data_digitacao)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS cc_pag ON calc_contratos (data_pagamento)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS sgp_dia (id INTEGER PRIMARY KEY AUTOINCREMENT, dia TEXT NOT NULL UNIQUE, dados TEXT NOT NULL, arquivo TEXT NULL, criado_em TEXT NOT NULL, criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS dna_esteira (proposta TEXT NOT NULL PRIMARY KEY, linha TEXT NOT NULL, digitada_em TEXT NOT NULL, agr TEXT NULL, paga_em TEXT NULL, paga_origem TEXT NULL, valor_pago REAL NULL, ultima_nao_paga TEXT NULL, primeira_vista TEXT NOT NULL, atualizada_em TEXT NOT NULL, ajustada_por INTEGER NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS esteira_paga ON dna_esteira (paga_em)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_meses (id INTEGER PRIMARY KEY AUTOINCREMENT, mes TEXT NOT NULL UNIQUE, aba TEXT NULL, dados TEXT NOT NULL, criado_em TEXT NOT NULL, criado_por INTEGER NULL)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS calc_periodos (mes TEXT NOT NULL PRIMARY KEY, status TEXT NOT NULL DEFAULT 'aberto', config TEXT NULL, iniciado_em TEXT NOT NULL, iniciado_por INTEGER NULL, fechado_em TEXT NULL, fechado_por INTEGER NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS fechados_dna (proposta TEXT NOT NULL PRIMARY KEY, cpf TEXT NULL, cliente TEXT NULL, produto TEXT NULL, valor REAL NULL, data TEXT NOT NULL, loja_id INTEGER NULL, loja_dna TEXT NULL, usuario_dna TEXT NULL, consultor_id INTEGER NULL, origem TEXT NOT NULL DEFAULT 'auto', acionamento_id INTEGER NULL, atribuido_por INTEGER NULL, atribuido_em TEXT NULL, sig TEXT NULL, atualizado_em TEXT NOT NULL)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS fdna_data ON fechados_dna (data)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS parcial_calc (id INTEGER PRIMARY KEY AUTOINCREMENT, mes TEXT NOT NULL, dados TEXT NOT NULL, hash TEXT NOT NULL, n INTEGER NOT NULL, criado_em TEXT NOT NULL, criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_propostas (ade TEXT NOT NULL PRIMARY KEY, loja TEXT NULL, nome_loja TEXT NULL, digitador_cpf TEXT NULL, digitado_em TEXT NULL, cod_situacao INTEGER NULL, situacao TEXT NULL, atividade TEXT NULL, valor REAL NULL, valor_bruto REAL NULL, pago_em TEXT NULL, status_em TEXT NULL, atualizado_em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_digitadores (cpf TEXT NOT NULL PRIMARY KEY, nome TEXT NOT NULL, origem TEXT NULL, atualizado_em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_consig (ade TEXT NOT NULL PRIMARY KEY, produto TEXT NOT NULL, servico TEXT NULL, loja TEXT NULL, nome_loja TEXT NULL, digitador_cpf TEXT NULL, digitado_em TEXT NULL, pago_em TEXT NULL, valor REAL NULL, valor_bruto REAL NULL, atualizado_em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_alertas (id INTEGER PRIMARY KEY AUTOINCREMENT, ade TEXT NOT NULL, chave TEXT NOT NULL UNIQUE, titulo TEXT NOT NULL, instrucao TEXT NULL, prazo TEXT NULL, servico TEXT NULL, loja TEXT NULL, nome_loja TEXT NULL, digitador_cpf TEXT NULL, criado_em TEXT NULL, visto_em TEXT NOT NULL, ativo INTEGER NOT NULL DEFAULT 1, resolvido_em TEXT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_seguros (proposta TEXT NOT NULL PRIMARY KEY, loja TEXT NULL, produto TEXT NULL, status TEXT NULL, digitado_em TEXT NULL, digitador_cpf TEXT NULL, atualizado_em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_anexos (id INTEGER PRIMARY KEY AUTOINCREMENT, ade TEXT NOT NULL, codigo INTEGER NOT NULL, descricao TEXT NULL, nome TEXT NULL, mime TEXT NOT NULL, tamanho INTEGER NOT NULL, arquivo TEXT NOT NULL, sha256 TEXT NOT NULL, criado_em TEXT NOT NULL, UNIQUE (ade, codigo))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_anexos_buscas (ade TEXT NOT NULL PRIMARY KEY, n INTEGER NOT NULL, em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_anexos_acessos (id INTEGER PRIMARY KEY AUTOINCREMENT, anexo_id INTEGER NOT NULL, usuario_id INTEGER NOT NULL, em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS nc_alertas_lidos (alerta_id INTEGER NOT NULL, perfil_id INTEGER NOT NULL, lido_em TEXT NOT NULL, PRIMARY KEY (alerta_id, perfil_id))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS rq_bi_checagens (id INTEGER PRIMARY KEY AUTOINCREMENT, em TEXT NOT NULL, arquivo TEXT NULL, mes INTEGER NULL, linhas INTEGER NULL, total INTEGER NOT NULL DEFAULT 0, entraram INTEGER NOT NULL DEFAULT 0, sairam INTEGER NOT NULL DEFAULT 0, mudaram INTEGER NOT NULL DEFAULT 0, por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS rq_bi_eventos (id INTEGER PRIMARY KEY AUTOINCREMENT, checagem_id INTEGER NOT NULL, adesao TEXT NOT NULL, evento TEXT NOT NULL, status TEXT NULL, status_ant TEXT NULL, em TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS rqbe_chec ON rq_bi_eventos (checagem_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS rqbe_ad ON rq_bi_eventos (adesao)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS extr_meses (id INTEGER PRIMARY KEY AUTOINCREMENT, tipo TEXT NOT NULL, mes TEXT NOT NULL, dados TEXT NOT NULL, arquivo TEXT NULL, atualizado_em TEXT NULL, fechado_em TEXT NOT NULL, fechado_por INTEGER NULL, UNIQUE (tipo, mes))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS fin_fechamentos (id INTEGER PRIMARY KEY AUTOINCREMENT, mes TEXT NOT NULL UNIQUE, dados TEXT NOT NULL, arquivo TEXT NULL, criado_em TEXT NOT NULL, criado_por INTEGER NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_periodos_log (id INTEGER PRIMARY KEY AUTOINCREMENT, mes TEXT NOT NULL, acao TEXT NOT NULL, motivo TEXT NULL, usuario_id INTEGER NOT NULL, em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_historico (id INTEGER PRIMARY KEY AUTOINCREMENT, contrato_id INTEGER NOT NULL, acao TEXT NOT NULL,
            antes TEXT NULL, depois TEXT NULL, usuario_id INTEGER NOT NULL, em TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS ch_contrato ON calc_historico (contrato_id)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_indicacoes (id INTEGER PRIMARY KEY AUTOINCREMENT, de_id INTEGER NOT NULL, loja_id INTEGER NULL, nome TEXT NULL, cpf TEXT NULL,
            telefone TEXT NULL, observacao TEXT NULL, dados TEXT NULL, status TEXT NOT NULL DEFAULT \'nova\', responsavel_id INTEGER NULL, pego_em TEXT NULL, criado_em TEXT NOT NULL, atualizado_em TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS ci_status ON calc_indicacoes (status)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_ind_arquivos (id INTEGER PRIMARY KEY AUTOINCREMENT, indicacao_id INTEGER NOT NULL, nome TEXT NOT NULL, tipo_doc TEXT NULL, mime TEXT NOT NULL,
            tamanho INTEGER NOT NULL, arquivo TEXT NOT NULL, sha256 TEXT NOT NULL, enviado_por INTEGER NOT NULL, criado_em TEXT NOT NULL, removido_por INTEGER NULL, removido_em TEXT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS cia_ind ON calc_ind_arquivos (indicacao_id)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS campanhas (id INTEGER PRIMARY KEY AUTOINCREMENT, titulo TEXT NOT NULL, resumo TEXT NOT NULL, texto TEXT NULL, inicio TEXT NOT NULL, fim TEXT NOT NULL, publico TEXT NOT NULL DEFAULT 'todos', regional TEXT NULL, niveis TEXT NULL, fixada INTEGER NOT NULL DEFAULT 0, img_arquivo TEXT NULL, img_mime TEXT NULL, img_w INTEGER NULL, img_h INTEGER NULL, pdf_arquivo TEXT NULL, pdf_nome TEXT NULL, pdf_tam INTEGER NULL, versao INTEGER NOT NULL DEFAULT 1, criado_por INTEGER NULL, criado_em TEXT NOT NULL, atualizado_por INTEGER NULL, atualizado_em TEXT NOT NULL, removido_por INTEGER NULL, removido_em TEXT NULL)");
        $pdo->exec('CREATE TABLE IF NOT EXISTS campanhas_lidas (id INTEGER PRIMARY KEY AUTOINCREMENT, campanha_id INTEGER NOT NULL, perfil_id INTEGER NOT NULL, versao INTEGER NOT NULL DEFAULT 1, lido_em TEXT NOT NULL, UNIQUE (campanha_id, perfil_id))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_ind_acessos (id INTEGER PRIMARY KEY AUTOINCREMENT, arquivo_id INTEGER NOT NULL, usuario_id INTEGER NOT NULL, acao TEXT NOT NULL, em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_ind_eventos (id INTEGER PRIMARY KEY AUTOINCREMENT, indicacao_id INTEGER NOT NULL, autor_id INTEGER NOT NULL, tipo TEXT NOT NULL, status_de TEXT NULL, status_para TEXT NULL, texto TEXT NULL, em TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS cie_ind ON calc_ind_eventos (indicacao_id)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS calc_ind_lidas (indicacao_id INTEGER NOT NULL, usuario_id INTEGER NOT NULL, visto_em TEXT NOT NULL, PRIMARY KEY (indicacao_id, usuario_id))');
        $pdo->exec('CREATE INDEX IF NOT EXISTS sg_consultor ON seguros (consultor_id)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS tentativas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL,
            em TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS sistema (chave TEXT NOT NULL PRIMARY KEY, valor TEXT NULL)');
        foreach ([
            'CREATE INDEX IF NOT EXISTS perfis_superior ON perfis (superior_id)',
            'CREATE INDEX IF NOT EXISTS acion_cpf ON acionamentos (cpf, data_contato, id)',
            'CREATE INDEX IF NOT EXISTS acion_consultor ON acionamentos (consultor_id)',
            'CREATE INDEX IF NOT EXISTS acion_data ON acionamentos (data_contato)',
            'CREATE INDEX IF NOT EXISTS acion_proximo ON acionamentos (proximo_contato)',
            'CREATE INDEX IF NOT EXISTS hist_acion ON historico (acionamento_id)',
            'CREATE INDEX IF NOT EXISTS tent_email ON tentativas (email, em)',
            'CREATE INDEX IF NOT EXISTS transf_cpf ON transferencias (cpf)',
            'CREATE INDEX IF NOT EXISTS transf_de ON transferencias (de_id)',
            'CREATE INDEX IF NOT EXISTS transf_para ON transferencias (para_id)',
            'CREATE INDEX IF NOT EXISTS transf_feito ON transferencias (feito_por)',
            'CREATE INDEX IF NOT EXISTS transf_em ON transferencias (em)',
            'CREATE INDEX IF NOT EXISTS refin_cpf ON refins (cpf)',
            'CREATE INDEX IF NOT EXISTS refin_consultor ON refins (consultor_id)',
            'CREATE INDEX IF NOT EXISTS refin_contrato ON refins (data_contrato)',
            'CREATE INDEX IF NOT EXISTS refin_data ON refins (data_refin)',
            'CREATE INDEX IF NOT EXISTS hist_refin ON historico_refin (refin_id)',
        ] as $sql) {
            $pdo->exec($sql);
        }
    }
}

// Atualiza um banco instalado por uma versão anterior: cria tabelas novas e
// acrescenta colunas novas. Pode rodar quantas vezes for preciso.
function atualizar_esquema()
{
    $pdo = db();
    criar_tabelas();
    $colunas = [
        ['perfis', 'loja_id', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['perfis', 'codigo', eh_mysql() ? 'VARCHAR(20) NULL' : 'TEXT NULL'],
        ['lojas', 'regional_id', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['acionamentos', 'ade', eh_mysql() ? 'VARCHAR(30) NULL' : 'TEXT NULL'],
        ['acionamentos', 'valor', eh_mysql() ? 'DECIMAL(14,2) NULL' : 'REAL NULL'],
        ['acionamentos', 'fase_importada', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['acionamentos', 'peso_fase', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['acionamentos', 'perdido', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['oportunidades', 'fase', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['perfis', 'notif_lidas', 'TEXT NULL'],
        ['perfis', 'token_dna', 'VARCHAR(64) NULL'],
        ['perfis', 'token_dna_dig', 'VARCHAR(64) NULL'],
        ['perfis', 'token_dna_auto', 'VARCHAR(64) NULL'],
        ['perfis', 'token_dna_ant', 'VARCHAR(64) NULL'],
        ['perfis', 'token_dna_base', 'VARCHAR(64) NULL'],
        ['perfis', 'token_dna_nc', 'VARCHAR(64) NULL'],   // 03/11/2026: favorito "★ Novo Consig"
        ['perfis', 'token_dna_doc', 'VARCHAR(64) NULL'],   // 04/11/2026: favorito "★ DNA Documentos"
        ['perfis', 'token_rq_auto', 'VARCHAR(64) NULL'],
        ['perfis', 'token_sg_auto', 'VARCHAR(64) NULL'],
        ['acionamentos', 'telefone2', eh_mysql() ? 'VARCHAR(30) NULL' : 'TEXT NULL'],
        ['acionamentos', 'telefone3', eh_mysql() ? 'VARCHAR(30) NULL' : 'TEXT NULL'],
        ['reconquista_envios', 'resumo', 'TEXT NULL'],
        ['reconquista', 'elegivel', eh_mysql() ? 'TINYINT NULL' : 'INTEGER NULL'],
        ['reconquista_contatos', 'telefone', eh_mysql() ? 'VARCHAR(30) NULL' : 'TEXT NULL'],
        ['reconquista_contatos', 'ade', eh_mysql() ? 'VARCHAR(30) NULL' : 'TEXT NULL'],
        ['dna_base', 'valor_aprovado', eh_mysql() ? 'DECIMAL(14,2) NULL' : 'REAL NULL'],
        ['acionamentos', 'valor_informado', eh_mysql() ? 'DECIMAL(14,2) NULL' : 'REAL NULL'],
        ['reconquista', 'responsavel_id', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['reconquista', 'atribuido_em', eh_mysql() ? 'DATETIME NULL' : 'TEXT NULL'],
        ['reconquista', 'loja_split', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        // base nova da Reconquista (15/10/2026): um cliente por CPF, com contato e endereço; a loja vem do consultor
        ['reconquista', 'formato', eh_mysql() ? 'VARCHAR(10) NULL' : 'TEXT NULL'],
        ['reconquista', 'cpf', eh_mysql() ? 'VARCHAR(11) NULL' : 'TEXT NULL'],
        ['reconquista', 'loja_fixa', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['reconquista', 'livre', eh_mysql() ? 'TINYINT NULL' : 'INTEGER NULL'],
        ['reconquista', 'telefones', eh_mysql() ? 'VARCHAR(120) NULL' : 'TEXT NULL'],
        ['reconquista', 'email', eh_mysql() ? 'VARCHAR(150) NULL' : 'TEXT NULL'],
        ['reconquista', 'nascimento', eh_mysql() ? 'DATE NULL' : 'TEXT NULL'],
        ['reconquista', 'uf', eh_mysql() ? 'VARCHAR(2) NULL' : 'TEXT NULL'],
        ['reconquista', 'cidade', eh_mysql() ? 'VARCHAR(80) NULL' : 'TEXT NULL'],
        ['reconquista', 'bairro', eh_mysql() ? 'VARCHAR(80) NULL' : 'TEXT NULL'],
        ['reconquista', 'endereco', eh_mysql() ? 'VARCHAR(200) NULL' : 'TEXT NULL'],
        ['reconquista', 'dt_producao', eh_mysql() ? 'DATE NULL' : 'TEXT NULL'],
        ['reconquista', 'cpf_consultor', eh_mysql() ? 'VARCHAR(11) NULL' : 'TEXT NULL'],
        ['reconquista', 'pmt', eh_mysql() ? 'DECIMAL(14,2) NULL' : 'REAL NULL'],
        ['reconquista', 'liberado', eh_mysql() ? 'DECIMAL(14,2) NULL' : 'REAL NULL'],
        ['calc_ind_arquivos', 'reaproveitado_de', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['calc_contratos', 'ades_anteriores', eh_mysql() ? 'VARCHAR(400) NULL' : 'TEXT NULL'],   // 28/10/2026: as ADEs que o contrato já teve (o sistema do banco troca a ADE)
        ['calc_contratos', 'indicacao_id', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],   // 28/10/2026: contrato lançado a partir de um ticket da Indicação
        ['calc_contratos', 'aprovado_por', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],   // quem aprovou o Pago (coordenador de consignado)
        ['calc_contratos', 'aprovado_em', eh_mysql() ? 'DATETIME NULL' : 'TEXT NULL'],
        ['calc_indicacoes', 'aguardando', eh_mysql() ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0'],   // 28/10/2026: quem atende pediu uma resposta a quem enviou
        ['calc_indicacoes', 'produto', eh_mysql() ? 'VARCHAR(20) NULL' : 'TEXT NULL'],
        ['calc_indicacoes', 'motivo', eh_mysql() ? 'VARCHAR(60) NULL' : 'TEXT NULL'],   // 30/10/2026: justificativa do "Finalizar: sem sucesso"
        ['calc_indicacoes', 'etapa', eh_mysql() ? 'VARCHAR(16) NULL' : 'TEXT NULL'],   // 04/11/2026: esteira do ticket em atendimento (digitacao / banco)
        ['calc_indicacoes', 'finalizado_em', eh_mysql() ? 'DATETIME NULL' : 'TEXT NULL'],   // 30/10/2026: quando foi finalizado (histórico)   // 29/10/2026: consignado ou clt (CLT/FGTS/Pessoal), escolhido por quem indica
        ['campanhas', 'niveis', eh_mysql() ? 'VARCHAR(60) NULL' : 'TEXT NULL'],   // 30/10/2026: hierarquias que veem a campanha (vazio = todas)
        ['reconquista', 'bi', 'TEXT NULL'],
        ['seguros', 'status', eh_mysql() ? "VARCHAR(12) NOT NULL DEFAULT 'pendente'" : "TEXT NOT NULL DEFAULT 'pendente'"],
        ['seguros', 'validado_por', eh_mysql() ? 'INT NULL' : 'INTEGER NULL'],
        ['seguros', 'validado_em', eh_mysql() ? 'DATETIME NULL' : 'TEXT NULL'],
        ['seguros', 'motivo', 'TEXT NULL'],
        ['seguros', 'produto', eh_mysql() ? 'VARCHAR(10) NULL' : 'TEXT NULL'],
        ['acionamentos', 'canal', eh_mysql() ? 'VARCHAR(20) NULL' : 'TEXT NULL'],
        ['oportunidades', 'valor', eh_mysql() ? 'DECIMAL(14,2) NULL' : 'REAL NULL'],
        ['oportunidades', 'motivo', eh_mysql() ? 'VARCHAR(30) NULL' : 'TEXT NULL'],
    ];
    foreach ($colunas as [$tabela, $coluna, $tipo]) {
        try { $pdo->query("SELECT $coluna FROM $tabela LIMIT 1"); }
        catch (Throwable $e) { $pdo->exec("ALTER TABLE $tabela ADD COLUMN $coluna $tipo"); }
    }
    // uma vez só: índice da ADE (conferência com a Base DNA) e o cadastro único de clientes preenchido com o que já existe
    $s = $pdo->prepare('SELECT valor FROM sistema WHERE chave = ?'); $s->execute(['clientes_unificados']);
    if ($s->fetchColumn() === false) {
        try { $pdo->exec(eh_mysql() ? 'CREATE INDEX acion_ade ON acionamentos (ade)' : 'CREATE INDEX IF NOT EXISTS acion_ade ON acionamentos (ade)'); } catch (Throwable $e) { /* já existe */ }
        clientes_unificar();
        $pdo->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['clientes_unificados', agora()]);
    }
}

/* ---------- Cadastro único de clientes (tabela carteira): um registro por CPF com nome e até 3 telefones ----------
   Todo nome/telefone novo digitado em qualquer aba (Agenda, Refins, Oportunidades, Reconquista) atualiza o cliente;
   o telefone mais recente fica em telefone1 e os anteriores descem (sem repetir). */
// $tel pode ser um telefone ou uma lista (Telefone 1, 2 e 3, nessa ordem): os informados ficam em cima, na ordem, e os antigos descem
function cliente_atualizar($cpf, $nome, $tel, $uid = null, $quando = null)
{
    $cpf = preg_replace('/\D/', '', (string)$cpf);
    if (strlen($cpf) !== 11) return;
    $nome = trim((string)$nome); $nome = $nome === '' ? null : mb_substr($nome, 0, 150);
    $novos = []; $digs = [];
    foreach ((array)$tel as $x) {
        $x = trim((string)$x); $d = preg_replace('/\D/', '', $x);
        if (strlen($d) < 10 || strlen($d) > 11 || in_array($d, $digs, true)) continue;
        $novos[] = mb_substr($x, 0, 30); $digs[] = $d;
    }
    $novos = array_slice($novos, 0, 3);
    $tel = $novos[0] ?? null;
    if ($nome === null && $tel === null) return;
    $pdo = db(); $t = $quando ?: agora();
    $s = $pdo->prepare('SELECT * FROM carteira WHERE cpf = ?'); $s->execute([$cpf]);
    $c = $s->fetch();
    if (!$c) {
        $p = array_pad($novos, 3, null);
        $pdo->prepare('INSERT INTO carteira (cpf, nome_cliente, telefone1, telefone2, telefone3, criado_em, atualizado_em, atualizado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$cpf, $nome, $p[0], $p[1], $p[2], $t, $t, $uid]);
        return;
    }
    $tels = [$c['telefone1'], $c['telefone2'], $c['telefone3']];
    if ($novos) {
        $tels = array_values(array_filter($tels, function ($x) use ($digs) { return $x !== null && $x !== '' && !in_array(preg_replace('/\D/', '', $x), $digs, true); }));
        $tels = array_pad(array_slice(array_merge($novos, $tels), 0, 3), 3, null);
    }
    $novoNome = $nome ?? $c['nome_cliente'];
    if ($novoNome === $c['nome_cliente'] && $tels === [$c['telefone1'], $c['telefone2'], $c['telefone3']]) return;
    $pdo->prepare('UPDATE carteira SET nome_cliente = ?, telefone1 = ?, telefone2 = ?, telefone3 = ?, atualizado_em = ?, atualizado_por = ? WHERE id = ?')
        ->execute([$novoNome, $tels[0], $tels[1], $tels[2], $t, $uid ?? $c['atualizado_por'], $c['id']]);
}
// preenche o cadastro único com os nomes e telefones que já estão nas outras bases (do mais antigo para o mais recente)
function clientes_unificar()
{
    @set_time_limit(600);
    $pdo = db();
    $fontes = [
        'SELECT cpf, nome_cliente AS nome, telefone AS tel, criado_em AS em FROM oportunidades',
        'SELECT cpf, nome_cliente AS nome, telefone AS tel, criado_em AS em FROM refins',
        'SELECT cpf, nome_cliente AS nome, telefone AS tel, criado_em AS em FROM acionamentos',
    ];
    $linhas = [];
    foreach ($fontes as $sql) { try { foreach ($pdo->query($sql) as $r) $linhas[] = $r; } catch (Throwable $e) { /* base ainda sem a tabela */ } }
    usort($linhas, function ($a, $b) { return strcmp((string)$a['em'], (string)$b['em']); });
    $pdo->beginTransaction();
    foreach ($linhas as $r) cliente_atualizar($r['cpf'], $r['nome'], $r['tel'], null, $r['em'] ?: null);
    $pdo->commit();
}

function esquema_atualizado()
{
    try {
        db()->query('SELECT loja_id, codigo FROM perfis LIMIT 1');
        db()->query('SELECT canal, ade, valor, fase_importada, peso_fase, perdido FROM acionamentos LIMIT 1');
        db()->query('SELECT regional_id FROM lojas LIMIT 1');
        db()->query('SELECT 1 FROM refins LIMIT 1');
        db()->query('SELECT valor, motivo, fase FROM oportunidades LIMIT 1');
        db()->query('SELECT notif_lidas, token_dna, token_dna_dig, token_dna_auto, token_dna_ant, token_dna_base, token_dna_nc, token_dna_doc FROM perfis LIMIT 1');
        db()->query('SELECT 1 FROM carteira LIMIT 1');
        db()->query('SELECT 1 FROM parcial_mix LIMIT 1');
        db()->query('SELECT 1 FROM parcial_desafio LIMIT 1');
        db()->query('SELECT 1 FROM parcial_cnc LIMIT 1');
        db()->query('SELECT 1 FROM parcial_baldes LIMIT 1');
        db()->query('SELECT 1 FROM parcial_acumulado LIMIT 1');
        db()->query('SELECT 1 FROM parcial_digitadas LIMIT 1');
        db()->query('SELECT 1 FROM parcial_nm LIMIT 1');
        db()->query('SELECT 1 FROM parcial_magico LIMIT 1');
        db()->query('SELECT 1 FROM reconquista_envios LIMIT 1');
        db()->query('SELECT 1 FROM reconquista_contatos LIMIT 1');
        db()->query('SELECT 1 FROM reconquista LIMIT 1');
        db()->query('SELECT 1 FROM dna_base LIMIT 1');
        db()->query('SELECT 1 FROM reconquista_historico LIMIT 1');
        db()->query('SELECT resumo FROM reconquista_envios LIMIT 1');
        db()->query('SELECT elegivel FROM reconquista LIMIT 1');
        db()->query('SELECT telefone, ade FROM reconquista_contatos LIMIT 1');
        db()->query('SELECT responsavel_id, atribuido_em, loja_split, formato, cpf, loja_fixa, livre, telefones, email, nascimento, uf, cidade, bairro, endereco, dt_producao, cpf_consultor, pmt, liberado FROM reconquista LIMIT 1');
        db()->query('SELECT 1 FROM dna_base_envios LIMIT 1');
        db()->query('SELECT valor_aprovado FROM dna_base LIMIT 1');
        db()->query('SELECT valor_informado FROM acionamentos LIMIT 1');
        db()->query('SELECT 1 FROM reconquista_manuais LIMIT 1');
        db()->query('SELECT status, validado_por, validado_em, motivo, produto FROM seguros LIMIT 1');
        db()->query('SELECT 1 FROM parcial_seguros LIMIT 1');
        db()->query('SELECT 1 FROM calc_contratos LIMIT 1');
        db()->query('SELECT 1 FROM calc_historico LIMIT 1');
        db()->query('SELECT 1 FROM calc_indicacoes LIMIT 1');
        db()->query('SELECT reaproveitado_de FROM calc_ind_arquivos LIMIT 1');
        db()->query('SELECT bi FROM reconquista LIMIT 1');
        db()->query('SELECT token_rq_auto, token_sg_auto FROM perfis LIMIT 1');
        db()->query('SELECT telefone2, telefone3 FROM acionamentos LIMIT 1');
        db()->query('SELECT 1 FROM campanhas LIMIT 1');
        db()->query('SELECT 1 FROM calc_meses LIMIT 1');
        db()->query('SELECT 1 FROM dna_esteira LIMIT 1');
        db()->query('SELECT 1 FROM sgp_dia LIMIT 1');
        db()->query('SELECT 1 FROM campanhas_lidas LIMIT 1');
        db()->query('SELECT 1 FROM calc_ind_acessos LIMIT 1');
        db()->query('SELECT 1 FROM calc_ind_eventos LIMIT 1');
        db()->query('SELECT 1 FROM calc_ind_lidas LIMIT 1');
        db()->query('SELECT aguardando, produto, motivo, finalizado_em, etapa FROM calc_indicacoes LIMIT 1');
        db()->query('SELECT indicacao_id, aprovado_por, aprovado_em, ades_anteriores FROM calc_contratos LIMIT 1');
        db()->query('SELECT 1 FROM calc_periodos LIMIT 1');
        db()->query('SELECT 1 FROM calc_periodos_log LIMIT 1');
        db()->query('SELECT 1 FROM parcial_calc LIMIT 1');
        db()->query('SELECT 1 FROM fin_fechamentos LIMIT 1');
        db()->query('SELECT 1 FROM extr_meses LIMIT 1');
        db()->query('SELECT 1 FROM rq_bi_checagens LIMIT 1');
        db()->query('SELECT 1 FROM nc_propostas LIMIT 1');
        db()->query('SELECT 1 FROM nc_digitadores LIMIT 1');
        db()->query('SELECT 1 FROM nc_consig LIMIT 1');
        db()->query('SELECT 1 FROM nc_alertas LIMIT 1');
        db()->query('SELECT 1 FROM nc_alertas_lidos LIMIT 1');
        db()->query('SELECT 1 FROM nc_seguros LIMIT 1');
        db()->query('SELECT 1 FROM nc_anexos LIMIT 1');
        db()->query('SELECT 1 FROM nc_anexos_buscas LIMIT 1');
        db()->query('SELECT 1 FROM nc_anexos_acessos LIMIT 1');
        db()->query('SELECT 1 FROM rq_bi_eventos LIMIT 1');
        db()->query('SELECT niveis FROM campanhas LIMIT 1');
        db()->query('SELECT 1 FROM fechados_dna LIMIT 1');
        $s = db()->prepare('SELECT 1 FROM sistema WHERE chave = ?'); $s->execute(['clientes_unificados']);
        if (!$s->fetchColumn()) return false;
        return true;
    } catch (Throwable $e) {
        return false;
    }
}
