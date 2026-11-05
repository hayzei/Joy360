<?php
/* =====================================================================
   AGENDA DE NEGÓCIOS — servidor
   Recebe os pedidos das telas (index.html), confere quem está logado e
   o que cada nível pode ver ou alterar, e grava no banco de dados.
   Não precisa editar este arquivo.
   ===================================================================== */

declare(strict_types=1);
define('AGENDA', true);
require __DIR__ . '/conexao.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

const NIVEIS = ['consultor', 'estagiario', 'supervisor', 'fera_consig', 'regional', 'coordenador', 'qualidade', 'financeiro', 'superintendente', 'master'];
// Coordenador de consignado: mesmos direitos de um regional, mas enxerga todas as regionais; não tem acesso às transferências
// Estagiário fica no mesmo degrau do consultor (abaixo do supervisor), mas não conta como consultor nas médias
// Fera Consignado (25/10/2026): abaixo do coordenador de consignado; por enquanto só a Calculadora › Indicação (pega os clientes indicados)
// Coordenadora da Qualidade (16/10/2026): por enquanto só vê a Reconquista inteira (sem registrar nada) e a Parcial de todas as regionais
const NIVEL_ORDEM = ['consultor' => 0, 'estagiario' => 0, 'supervisor' => 1, 'fera_consig' => 1, 'regional' => 2, 'coordenador' => 2, 'qualidade' => 2, 'financeiro' => 2, 'superintendente' => 3, 'master' => 4];
const NIVEL_NOME = ['consultor' => 'Fera', 'estagiario' => 'Estagiário', 'supervisor' => 'Supervisor', 'fera_consig' => 'Fera Consignado', 'regional' => 'Regional', 'coordenador' => 'Coordenador de consignado', 'qualidade' => 'Coordenadora da Qualidade', 'financeiro' => 'Financeiro', 'superintendente' => 'Superintendente', 'master' => 'Master'];
const RESULTADOS = ['recusou', 'sem_interesse', 'nao_atendeu', 'retornar', 'interessado', 'fechou', 'outro'];
const CANAIS = ['whatsapp', 'ligacao', 'mola', 'presencial'];
const TIPOS_OPORTUNIDADE = ['inativo', 'super_conta', 'refin'];
const MOTIVOS_RECUSA = ['rd', 'bancos_nao_trabalhamos'];
const MAX_TENTATIVAS = 5;
const MINUTOS_BLOQUEIO = 15;

/* ----------------------------- respostas ----------------------------- */
class ErroAgenda extends Exception
{
    public $status;
    public function __construct($msg, $status = 400) { parent::__construct($msg); $this->status = $status; }
}
function falha($msg, $status = 400) { throw new ErroAgenda($msg, $status); }
function enviar($dados) { echo json_encode(['ok' => true, 'dados' => $dados], JSON_UNESCAPED_UNICODE); exit; }

/* ------------------------------- sessão ------------------------------- */
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
if ($https) header('Strict-Transport-Security: max-age=31536000');   // LGPD (30/10/2026): o navegador usa sempre https neste site
session_name('agenda_negocios');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
// o favorito "Enviar para a Agenda" vem de outro site (o DNA) sem o cookie da sessão: não abre sessão para não derrubar quem está logado
if (!(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (($_POST['favorito'] ?? '') === 'dna' || in_array($_POST['envio'] ?? '', ['reconquista', 'seguros'], true)))) session_start();

function nivel_n($n) { return NIVEL_ORDEM[$n] ?? -1; }
// Parcial: quem vê todas as regionais (superintendente, Master, coordenador de consignado e coordenadora da qualidade)
function ve_todas_regionais($me) { return nivel_n($me['nivel']) >= nivel_n('superintendente') || in_array($me['nivel'], ['coordenador', 'qualidade'], true); }
function texto($v, $max)
{
    $v = trim((string)($v ?? ''));
    if ($v === '') return null;
    if (function_exists('mb_substr')) return mb_substr($v, 0, $max);
    return substr($v, 0, $max);
}
function data_valida($v)
{
    if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return false;
    [$a, $m, $d] = array_map('intval', explode('-', $v));
    return checkdate($m, $d, $a);
}
function cpf_valido($c)
{
    if (!preg_match('/^\d{11}$/', $c) || preg_match('/^(\d)\1{10}$/', $c)) return false;
    for ($t = 9; $t < 11; $t++) {
        $s = 0;
        for ($i = 0; $i < $t; $i++) $s += (int)$c[$i] * ($t + 1 - $i);
        if ((($s * 10) % 11) % 10 !== (int)$c[$t]) return false;
    }
    return true;
}

/* ------------------------------- perfis ------------------------------- */
function perfil_publico($p)
{
    return [
        'id' => (string)$p['id'],
        'nome' => $p['nome'],
        'email' => $p['email'],
        'nivel' => $p['nivel'],
        'superior_id' => $p['superior_id'] === null ? null : (string)$p['superior_id'],
        'loja_id' => isset($p['loja_id']) && $p['loja_id'] !== null ? (string)$p['loja_id'] : null,
        'codigo' => isset($p['codigo']) && $p['codigo'] !== null ? (string)$p['codigo'] : null,
        'ativo' => (bool)(int)$p['ativo'],
        'trocar_senha' => (bool)(int)$p['trocar_senha'],
        'criado_em' => str_replace(' ', 'T', (string)$p['criado_em']),
    ];
}
// código curto da regional (ex.: RJ1, SP), usado nos relatórios
function codigo_regional($v)
{
    $v = strtoupper(trim((string)($v ?? '')));
    if ($v === '') return null;
    if (!preg_match('/^[A-Z0-9 \-]{1,10}$/u', $v)) falha('O código da regional deve ter até 10 letras ou números (ex.: RJ1).');
    return $v;
}
// código da regional de quem está logado: a própria (regional) ou a regional da loja dele / da loja de quem está acima
function minha_regional_codigo($me, $perfis)
{
    $por_id = [];
    foreach ($perfis as $p) $por_id[(int)$p['id']] = $p;
    $sl = db()->prepare('SELECT regional_id FROM lojas WHERE id = ?');
    $p = $me;
    for ($i = 0; $p && $i < 10; $i++) {
        if ($p['nivel'] === 'regional') return $p['codigo'] ? strtoupper(trim($p['codigo'])) : null;
        if (!empty($p['loja_id'])) {
            $sl->execute([(int)$p['loja_id']]);
            $r = (int)$sl->fetchColumn();
            if ($r && isset($por_id[$r]) && $por_id[$r]['codigo']) return strtoupper(trim($por_id[$r]['codigo']));
        }
        $p = $p['superior_id'] ? ($por_id[(int)$p['superior_id']] ?? null) : null;
    }
    return null;
}
// confere e normaliza a parcial MIX lida da planilha
function corta_txt($v, $ini, $n) { return function_exists('mb_substr') ? mb_substr($v, $ini, $n) : substr($v, $ini, $n); }
function parcial_mix_valida($d)
{
    if (!is_array($d)) falha('Parcial inválida.');
    $cab = function ($c) {
        if (!is_array($c) || count($c) !== 10) falha('Cabeçalho da parcial inválido.');
        return array_map(function ($v) { return corta_txt(trim((string)$v), 0, 40); }, array_values($c));
    };
    $linha = function ($l) {
        if (!is_array($l) || count($l) !== 10) falha('Linha da parcial inválida.');
        $l = array_values($l);
        $o = [corta_txt(trim((string)$l[0]), 0, 20), corta_txt(trim((string)$l[1]), 0, 80)];
        for ($i = 2; $i < 10; $i++) { $v = is_numeric($l[$i]) ? (float)$l[$i] : 0.0; $o[] = is_finite($v) ? $v : 0.0; }
        return $o;
    };
    $coord = is_array($d['coord'] ?? null) ? $d['coord'] : [];
    $lojas = is_array($d['lojas'] ?? null) ? $d['lojas'] : [];
    if (!$lojas) falha('Nenhuma loja na parcial.');
    if (count($coord) > 30 || count($lojas) > 300) falha('Parcial grande demais. Confira a planilha.');
    return [
        'cab_coord' => $cab($d['cab_coord'] ?? null), 'cab_lojas' => $cab($d['cab_lojas'] ?? null),
        'coord' => array_map($linha, array_values($coord)), 'lojas' => array_map($linha, array_values($lojas)),
        'total' => $linha($d['total'] ?? null),
        'du' => max(0, min(31, (int)($d['du'] ?? 0))), 'dp' => max(0, min(31, (int)($d['dp'] ?? 0))),
    ];
}
// Desafio do dia e Parcial CNC (aba "Visão CNC"): Regional, Coordenadora/Time e 6 números
function parcial_desafio_valida($d, $nome = 'Desafio do dia')
{
    if (!is_array($d)) falha($nome . ' inválido.');
    $cab = function ($c) use ($nome) {
        if (!is_array($c) || count($c) !== 8) falha('Cabeçalho do ' . $nome . ' inválido.');
        return array_map(function ($v) { return corta_txt(trim((string)$v), 0, 40); }, array_values($c));
    };
    $linha = function ($l) use ($nome) {
        if (!is_array($l) || count($l) !== 8) falha('Linha do ' . $nome . ' inválida.');
        $l = array_values($l);
        $o = [corta_txt(trim((string)$l[0]), 0, 20), corta_txt(trim((string)$l[1]), 0, 80)];
        for ($i = 2; $i < 8; $i++) { $v = is_numeric($l[$i]) ? (float)$l[$i] : 0.0; $o[] = is_finite($v) ? $v : 0.0; }
        return $o;
    };
    $coord = is_array($d['coord'] ?? null) ? $d['coord'] : [];
    $lojas = is_array($d['lojas'] ?? null) ? $d['lojas'] : [];
    if (!$lojas) falha('Nenhum time no ' . $nome . '.');
    if (count($coord) > 30 || count($lojas) > 300) falha($nome . ' grande demais. Confira a planilha.');
    $out = ['cab_coord' => $cab($d['cab_coord'] ?? null), 'cab_lojas' => $cab($d['cab_lojas'] ?? null),
        'coord' => array_map($linha, array_values($coord)), 'lojas' => array_map($linha, array_values($lojas)), 'total' => $linha($d['total'] ?? null)];
    // Desafio do dia: a coluna A da Visão CNC (franquia ou fera) de cada time, para montar a parcial a partir das Digitadas do dia
    if (is_array($d['chaves'] ?? null) && count($d['chaves']) === count($lojas))
        $out['chaves'] = array_map(function ($c) { return corta_txt(trim((string)$c), 0, 150); }, array_values($d['chaves']));
    return $out;
}
// Baldes: as abas da planilha (CRM, CRM Carência, Campanha, Campanha realizada…), cada uma com colunas e linhas
function parcial_baldes_valida($d)
{
    $abas = is_array($d['abas'] ?? null) ? array_values($d['abas']) : [];
    if (!$abas || count($abas) > 12) falha('Planilha dos Baldes inválida.');
    $out = [];
    foreach ($abas as $a) {
        $cols = is_array($a['cols'] ?? null) ? array_values($a['cols']) : [];
        $linhas = is_array($a['linhas'] ?? null) ? array_values($a['linhas']) : [];
        if (!$cols || count($cols) > 80 || count($linhas) > 600) falha('Planilha dos Baldes grande demais.');
        $cols = array_map(function ($c) { return corta_txt(trim((string)$c), 0, 80); }, $cols);
        $n = count($cols);
        $ls = [];
        foreach ($linhas as $l) {
            if (!is_array($l)) continue;
            $l = array_values($l);
            $o = [corta_txt(trim((string)($l[0] ?? '')), 0, 150)];
            for ($i = 1; $i < $n; $i++) { $v = $l[$i] ?? null; $o[] = is_numeric($v) ? (float)$v : ($v === null || $v === '' ? null : corta_txt((string)$v, 0, 60)); }
            $ls[] = $o;
        }
        $out[] = ['nome' => corta_txt(trim((string)($a['nome'] ?? '')), 0, 60), 'cols' => $cols, 'linhas' => $ls];
    }
    return ['abas' => $out];
}
// Acumulado CNC (aba Extração): propostas pagas extraídas do portal do BMG (sem o nome do cliente)
// linha: [pagamento AAAA-MM-DD, digitação, proposta, loja, consultor, grupo, produto, origem, valor]
function parcial_acumulado_valida($d)
{
    if (!is_array($d)) falha('Extração inválida.');
    $mes = (string)($d['mes'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}$/', $mes)) falha('Mês da extração inválido.');
    $linhas = is_array($d['linhas'] ?? null) ? array_values($d['linhas']) : [];
    if (!$linhas) falha('A extração não tem propostas.');
    if (count($linhas) > 20000) falha('Extração grande demais.');
    $t = function ($v, $n) { return corta_txt(trim((string)($v ?? '')), 0, $n); };
    $out = [];
    foreach ($linhas as $l) {
        if (!is_array($l)) continue;
        $l = array_values($l);
        $pag = (string)($l[0] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pag) || !is_numeric($l[8] ?? null)) continue;
        if ((string)($l[7] ?? '') === NC_ORIGEM) continue;   // Novo Consig: fica na tabela própria
        $out[] = [$pag, $t($l[1], 19), $t($l[2], 20), $t($l[3], 150), $t($l[4], 100), $t($l[5], 60), $t($l[6], 80), $t($l[7], 80), round((float)$l[8], 2)];
    }
    if (!$out) falha('A extração não tem propostas válidas.');
    $arqs = is_array($d['arquivos'] ?? null) ? array_slice(array_map(function ($a) use ($t) { return $t($a, 150); }, $d['arquivos']), 0, 20) : [];
    return ['mes' => $mes, 'linhas' => $out, 'arquivos' => $arqs];
}
// Digitadas do dia (aba Extração): relatório de acompanhamento de propostas do DNA, sem nome/CPF/matrícula do cliente
// linha: [implantação AAAA-MM-DD, hora, data status AAAA-MM-DD, proposta, código da loja, nome da loja, usuário (fera), agrupamento, situação, produto, valor digitado, valor aprovado]
function parcial_digitadas_valida($d)
{
    if (!is_array($d)) falha('Extração inválida.');
    $dia = (string)($d['dia'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia)) falha('Data da parcial inválida.');
    $linhas = is_array($d['linhas'] ?? null) ? array_values($d['linhas']) : [];
    if (!$linhas) falha('A extração não tem propostas.');
    if (count($linhas) > 20000) falha('Extração grande demais.');
    $t = function ($v, $n) { return corta_txt(trim((string)($v ?? '')), 0, $n); };
    $dt = function ($v) { $v = (string)$v; return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : ''; };
    $out = [];
    foreach ($linhas as $l) {
        if (!is_array($l)) continue;
        $l = array_values($l);
        if ($dt($l[0] ?? '') === '' || !is_numeric($l[10] ?? null) || !is_numeric($l[11] ?? null)) continue;
        $out[] = [$dt($l[0]), $t($l[1], 8), $dt($l[2] ?? ''), $t($l[3], 20), $t($l[4], 20), $t($l[5], 150), $t($l[6], 100), $t($l[7], 40), $t($l[8], 80), $t($l[9], 100), round((float)$l[10], 2), round((float)$l[11], 2)];
    }
    if (!$out) falha('A extração não tem propostas válidas.');
    $res = ['dia' => $dia, 'linhas' => $out];
    // pagas no dia que foram digitadas em outro dia (do relatório de Propostas Pagas): [pagamento, data da digitação, proposta, código, consultor, valor]
    if (is_array($d['pagas'] ?? null)) {
        $res['pagas'] = [];
        foreach (array_slice(array_values($d['pagas']), 0, 5000) as $l) {
            if (!is_array($l)) continue;
            $l = array_values($l);
            if ($dt($l[0] ?? '') === '' || !is_numeric($l[5] ?? null)) continue;
            $res['pagas'][] = [$dt($l[0]), $dt($l[1] ?? ''), $t($l[2], 20), $t($l[3], 20), $t($l[4], 100), round((float)$l[5], 2)];
        }
    }
    return $res;
}
// Número mágico (aba Extração): metas do mês tiradas da planilha de Planejamento (abas Acompanhamento e Acompanhamento FERAS).
// A produção vem do Acumulado CNC; aqui ficam só as metas: du (dias úteis), coord [regional, coordenadora],
// times [chave da coluna A (franquia ou fera), regional, time, desafio NM], feras [nome completo, time, apelido, desafio NM, desafio CNC]
function parcial_nm_valida($d)
{
    if (!is_array($d)) falha('Planejamento inválido.');
    $t = function ($v, $n) { return corta_txt(trim((string)($v ?? '')), 0, $n); };
    $num = function ($v) { return is_numeric($v) ? round((float)$v, 2) : null; };
    $du = (int)($d['du'] ?? 0);
    if ($du < 1 || $du > 31) falha('Informe os dias úteis do mês (entre 1 e 31).');
    $mes = (string)($d['mes'] ?? '');
    if ($mes !== '' && !preg_match('/^\d{4}-\d{2}$/', $mes)) falha('Mês inválido.');
    $lista = function ($k, $max) use ($d) { $x = is_array($d[$k] ?? null) ? array_values($d[$k]) : []; if (count($x) > $max) falha('Planejamento grande demais.'); return $x; };
    $coord = []; foreach ($lista('coord', 30) as $l) { if (!is_array($l)) continue; $l = array_values($l); $coord[] = [$t($l[0] ?? '', 20), $t($l[1] ?? '', 60)]; }
    $times = []; foreach ($lista('times', 150) as $l) { if (!is_array($l)) continue; $l = array_values($l); if ($t($l[2] ?? '', 60) === '') continue; $times[] = [$t($l[0] ?? '', 150), $t($l[1] ?? '', 20), $t($l[2], 60), $num($l[3] ?? null)]; }
    $feras = []; foreach ($lista('feras', 500) as $l) { if (!is_array($l)) continue; $l = array_values($l); if ($t($l[0] ?? '', 100) === '' && $t($l[2] ?? '', 60) === '') continue; $feras[] = [$t($l[0] ?? '', 100), $t($l[1] ?? '', 60), $t($l[2] ?? '', 60), $num($l[3] ?? null), $num($l[4] ?? null)]; }
    if (!$times) falha('Não achei os times com o desafio na aba Acompanhamento.');
    // Total NM e Total CNC digitados à mão nas feras de alguns times: chave "time|fera" => [nm, cnc]
    $manuais = [];
    foreach ((is_array($d['manuais'] ?? null) ? array_slice($d['manuais'], 0, 500, true) : []) as $k => $v) {
        if (!is_array($v)) continue; $v = array_values($v);
        $a = $num($v[0] ?? null); $b = $num($v[1] ?? null);
        if ($a === null && $b === null) continue;
        $manuais[corta_txt((string)$k, 0, 200)] = [$a, $b];
    }
    $res = ['mes' => $mes, 'du' => $du, 'coord' => $coord, 'times' => $times, 'feras' => $feras, 'manuais' => (object)$manuais];
    // lojas com os números digitados à mão (visão Lojas): chave "time" => [qtd super conta, qtd novo+inativo, R$ super conta, R$ novo+inativo, total NM]
    $ml = [];
    foreach ((is_array($d['manuais_loja'] ?? null) ? array_slice($d['manuais_loja'], 0, 50, true) : []) as $k => $v) {
        if (!is_array($v)) continue; $v = array_values($v);
        $vs = []; for ($i = 0; $i < 5; $i++) $vs[] = $num($v[$i] ?? null);
        if (count(array_filter($vs, function ($x) { return $x !== null; })) === 0) continue;
        $ml[corta_txt((string)$k, 0, 100)] = $vs;
    }
    $res['manuais_loja'] = (object)$ml;
    // feras tiradas da visão Feras (chaves "time|fera"); sem a lista, o site usa as padrões
    if (is_array($d['ocultas'] ?? null)) $res['ocultas'] = array_values(array_unique(array_map(function ($k) { return corta_txt(trim((string)$k), 0, 200); }, array_slice(array_values($d['ocultas']), 0, 300))));
    return $res;
}
// Número Mágico publicado para o time (Parcial › Número Mágico): o retrato da aba Dados › Número mágico.
// coord e lojas: [regional, coordenadora/time, qtd super conta, qtd novo+inativo, R$ super conta, R$ novo+inativo, total NM, desafio, diária, atg %, projeção $]
// feras: [regional, time, fera (apelido), total NM, total CNC, desafio NM, desafio CNC, diária NM, projeção % NM, projeção % CNC]
function parcial_magico_valida($d)
{
    if (!is_array($d)) falha('Número Mágico inválido.');
    $n = function ($v) { if ($v === null || $v === '' || !is_numeric($v)) return null; $v = (float)$v; return is_finite($v) ? round($v, 4) : null; };
    $linha = function ($l, $txt, $nums) use ($n) {
        if (!is_array($l) || count($l) !== $txt + $nums) falha('Linha do Número Mágico inválida.');
        $l = array_values($l); $o = [];
        for ($i = 0; $i < $txt; $i++) $o[] = corta_txt(trim((string)($l[$i] ?? '')), 0, $i === 0 ? 20 : 80);
        for ($i = $txt; $i < $txt + $nums; $i++) $o[] = $n($l[$i]);
        return $o;
    };
    $lista = function ($k, $max, $txt, $nums) use ($d, $linha) {
        $x = is_array($d[$k] ?? null) ? array_values($d[$k]) : [];
        if (count($x) > $max) falha('Número Mágico grande demais.');
        return array_map(function ($l) use ($linha, $txt, $nums) { return $linha($l, $txt, $nums); }, $x);
    };
    $mes = (string)($d['mes'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}$/', $mes)) falha('Mês do Número Mágico inválido.');
    $lojas = $lista('lojas', 200, 2, 9);
    if (!$lojas) falha('Nenhum time no Número Mágico.');
    // dias úteis percorridos: informados no envio, entre 1 e os dias úteis do mês
    $du = (int)($d['du'] ?? 0); $dp = (int)($d['dp'] ?? 0);
    if ($du > 0 && ($dp < 1 || $dp > $du)) falha("Os dias úteis percorridos devem ficar entre 1 e $du.");
    return [
        'mes' => $mes,
        'du' => max(0, min(31, (int)($d['du'] ?? 0))), 'dp' => max(0, min(31, (int)($d['dp'] ?? 0))), 'falta' => max(0, min(31, (int)($d['falta'] ?? 0))),
        'fonte' => corta_txt(trim((string)($d['fonte'] ?? '')), 0, 40),
        'coord' => $lista('coord', 30, 2, 9), 'lojas' => $lojas, 'total' => $linha($d['total'] ?? null, 2, 9),
        'feras' => $lista('feras', 600, 3, 7),
    ];
}
// junta as extrações por Proposta e por Status (a mesma proposta pode vir nas duas)
function digitadas_juntar($listas, $diaFixo = null)
{
    // se a mesma proposta vier diferente nas duas, vale a extração por Proposta (como na planilha): a de Status entra primeiro
    $listas = array_values(array_filter($listas, function ($x) { return $x && $x['dia']; }));
    $dia = null;
    foreach ($listas as $x) if ($dia === null || $x['dia'] > $dia) $dia = $x['dia'];
    if ($diaFixo) $dia = $diaFixo;   // dia escolhido na hora da extração
    $temAntigas = function ($x) use ($dia) { foreach ($x['linhas'] as $l) if ($l[0] < $dia) return 1; return 0; };
    usort($listas, function ($a, $b) use ($temAntigas) { return $temAntigas($b) - $temAntigas($a); });
    $mapa = [];
    foreach ($listas as $x)
        foreach ($x['linhas'] as $k => $l) $mapa[$l[3] !== '' ? $l[3] : ($x['dia'] . '#' . $k . '#' . count($mapa))] = $l;
    return ['dia' => $dia, 'linhas' => array_values($mapa)];
}
// das propostas pagas (linhas do acumulado), as pagas no dia e digitadas antes dele
function pagas_outro_dia($linhas, $dia)
{
    $out = [];
    foreach ($linhas as $l) {
        $dig = substr((string)($l[1] ?? ''), 0, 10);
        if (($l[0] ?? '') === $dia && $dig !== '' && $dig < $dia) $out[] = [$l[0], $dig, $l[2], codigo_franquia($l[3]) ?: $l[3], $l[4], $l[8]];
    }
    return $out;
}
// ---------- Robô do DNA (relatorio.help.com.br): busca as propostas pagas direto do portal ----------
// usuário e senha ficam só no config.php: 'dna' => ['usuario' => '...', 'senha' => '...']
function dna_config()
{
    global $CONFIG;
    $d = is_array($CONFIG['dna'] ?? null) ? $CONFIG['dna'] : [];
    return ['usuario' => trim((string)($d['usuario'] ?? '')), 'senha' => (string)($d['senha'] ?? ''),
        // endereços do portal (só mudam se o BMG trocar o endereço do DNA)
        'relatorio' => rtrim((string)($d['relatorio'] ?? DNA_RELATORIO), '/'), 'cas' => (string)($d['cas'] ?? DNA_CAS)];
}
// o portal extrai no máximo meio mês por vez: do dia 01 ao 16 e do dia 17 até hoje
function dna_periodos($hoje)
{
    $mes = substr($hoje, 0, 8);
    if ((int)substr($hoje, 8, 2) <= 16) return [[$mes . '01', $hoje]];
    return [[$mes . '01', $mes . '16'], [$mes . '17', $hoje]];
}
// filtros do relatório de propostas pagas, iguais aos que o portal manda (grupoProduto 1 = Crédito na Conta)
// as datas vão como meia-noite de Brasília em UTC (T03:00:00.000Z) e o período inclui o dia inicial e o final
function dna_filtros($de, $ate, $login)
{
    $utc = function ($d) { return $d . 'T03:00:00.000Z'; };
    return ['dataInicial' => $utc($de), 'dataFinal' => $utc($ate), 'entidade' => null,
        'correspondente' => ['id' => null, 'codigoLoja' => null, 'nome' => null, 'nomeFantasia' => null, 'identificador' => null, 'uf' => null, 'grupoLoja' => null,
            'ativo' => false, 'lojaFranqueada' => false, 'atentimentoCallCenter' => false, 'endereco' => null, 'corCodigo' => null, 'lojaMatriz' => false],
        'grupo' => null, 'ocorrencia' => null, 'proposta' => null, 'status' => [], 'statusConsig' => null, 'cpf' => null, 'subStatus' => null,
        'grupoProduto' => 1, 'produto' => null, 'statusFormalizacaoEletronica' => null, 'dispositivo' => null, 'tipoDocumentacao' => null, 'seguro' => null,
        'maisSaude' => null, 'origemProducao' => null, 'usuario' => null, 'tipoHierarquia' => null, 'filtroPorDataPropostaOuDataStatus' => 1,
        'pesquisarAoIniciar' => false, 'agrupamento' => null, 'agrupamentoResponsavel' => null, 'pesquisarBaseHistorica' => false, 'tipoFormalizacao' => null,
        'tipoVendaFacil' => null, 'exigeIntervencao' => null, 'canalDeVenda' => null, 'visaoExportacao' => null, 'nomeCliente' => '', 'tipoFormaEntregaCartao' => null,
        'login' => $login, 'contemPeriodoInicialEFinal' => true, 'hierarquiaComercial' => false, 'grupoProdutoEnum' => ['id' => -1]];
}
// devolve as propostas pagas de um período: [pagamento AAAA-MM-DD, digitação, proposta, loja, consultor, grupo, produto, origem, valor]
const DNA_RELATORIO = 'https://relatorio.help.com.br';
const DNA_CAS = 'https://portalfranqueado.help.com.br/cas/login';
const DNA_NAVEGADOR = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36';
// sessão do robô: cookies num arquivo temporário (JSESSIONID, CSRF-TOKEN e o cookie do balanceador)
function dna_sessao()
{
    static $jar = null;
    if ($jar === null) { $jar = tempnam(sys_get_temp_dir(), 'dna'); register_shutdown_function(function () use (&$jar) { @unlink($jar); }); }
    return $jar;
}
function dna_http($metodo, $url, $corpo = null, $extra = [])
{
    if (!function_exists('curl_init')) falha('O servidor não tem a extensão cURL do PHP, que o robô do DNA precisa.', 500);
    $c = curl_init($url);
    $cab = array_merge(['User-Agent: ' . DNA_NAVEGADOR, 'Accept: application/json, text/plain, */*', 'Accept-Language: pt-BR,pt;q=0.9'], $extra);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 8, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_COOKIEJAR => dna_sessao(), CURLOPT_COOKIEFILE => dna_sessao(), CURLOPT_ENCODING => '', CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_HTTPHEADER => $cab]);
    if ($corpo !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $corpo);
    $resp = curl_exec($c);
    if ($resp === false) { $e = curl_error($c); curl_close($c); falha('Não consegui falar com o DNA: ' . $e, 502); }
    $cod = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); $tipo = (string)curl_getinfo($c, CURLINFO_CONTENT_TYPE); $fim = (string)curl_getinfo($c, CURLINFO_EFFECTIVE_URL);
    curl_close($c);
    return ['codigo' => $cod, 'tipo' => $tipo, 'corpo' => $resp, 'url' => $fim];
}
// valor de um cookie guardado na sessão do robô (ex.: CSRF-TOKEN, que o portal exige de volta no cabeçalho X-Csrf-Token)
function dna_cookie($nome)
{
    foreach (@file(dna_sessao(), FILE_IGNORE_NEW_LINES) ?: [] as $l) {
        $l = preg_replace('/^#HttpOnly_/', '', $l);
        if ($l === '' || $l[0] === '#') continue;
        $p = explode("\t", $l);
        if (count($p) >= 7 && $p[5] === $nome) return $p[6];
    }
    return null;
}
// lê o formulário de login da página do CAS: endereço, campos escondidos e os nomes dos campos de usuário e senha
function dna_formulario($html, $base)
{
    if (!class_exists('DOMDocument')) falha('O servidor não tem a extensão DOM do PHP, que o robô do DNA precisa.', 500);
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    foreach ($dom->getElementsByTagName('form') as $f) {
        $campos = []; $usuario = null; $senha = null;
        foreach ($f->getElementsByTagName('input') as $i) {
            $nome = $i->getAttribute('name'); $tipo = strtolower($i->getAttribute('type') ?: 'text');
            if ($nome === '') continue;
            if ($tipo === 'password') { $senha = $nome; continue; }
            if (in_array($tipo, ['text', 'email', 'tel', 'number'], true) && $usuario === null) { $usuario = $nome; continue; }
            if (in_array($tipo, ['checkbox', 'radio'], true) && !$i->hasAttribute('checked')) continue;
            if (in_array($tipo, ['submit', 'button', 'image'], true)) continue;
            $campos[$nome] = $i->getAttribute('value');
        }
        foreach ($f->getElementsByTagName('button') as $b) if ($b->getAttribute('name') !== '' && !isset($campos[$b->getAttribute('name')])) $campos[$b->getAttribute('name')] = $b->getAttribute('value');
        if ($usuario === null && $senha === null) continue;
        $acao = $f->getAttribute('action');
        if ($acao === '') $acao = $base;
        elseif (!preg_match('#^https?://#i', $acao)) {
            $u = parse_url($base);
            $raiz = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
            $acao = $acao[0] === '/' ? $raiz . $acao : preg_replace('#/[^/]*$#', '/', $u['path'] ?? '/') . $acao;
            if ($acao[0] === '/') $acao = $raiz . $acao;
        }
        return ['acao' => html_entity_decode($acao), 'campos' => $campos, 'usuario' => $usuario, 'senha' => $senha];
    }
    return null;
}
// mensagem de erro que o CAS mostra na tela (ex.: usuário ou senha inválidos)
function dna_erro_tela($html)
{
    if (preg_match('#<(?:div|span|p)[^>]*class="[^"]*(?:error|errors|alert|danger|mensagem)[^"]*"[^>]*>(.*?)</(?:div|span|p)>#is', $html, $m)) {
        $t = trim(preg_replace('/\s+/', ' ', strip_tags($m[1])));
        if ($t !== '') return corta_txt($t, 0, 200);
    }
    return null;
}
// entra no DNA pelo CAS (portalfranqueado.help.com.br) e abre a sessão do relatório (relatorio.help.com.br)
function dna_entrar($cfg)
{
    $servico = $cfg['relatorio'] . '/login/cas';
    $url = $cfg['cas'] . '?service=' . rawurlencode($servico);
    $r = dna_http('GET', $url, null, ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8']);
    $hostRel = parse_url($cfg['relatorio'], PHP_URL_HOST);
    // a tela de login pode ter uma ou duas etapas (identificação e senha): preenche o que cada etapa pedir
    for ($etapa = 0; $etapa < 3; $etapa++) {
        if (parse_url($r['url'], PHP_URL_HOST) === $hostRel && $r['codigo'] < 400) break;   // já voltou logado para o relatório
        if ($r['codigo'] >= 400) falha('O portal de login do DNA respondeu com erro ' . $r['codigo'] . '.', 502);
        $f = dna_formulario($r['corpo'], $r['url']);
        if (!$f) falha('Não achei o formulário de login do DNA. O portal pode ter mudado.', 502);
        if ($etapa > 0 && $f['senha'] !== null && ($erro = dna_erro_tela($r['corpo']))) falha('O DNA recusou o login: ' . $erro, 422);
        $dados = $f['campos'];
        if ($f['usuario'] !== null) $dados[$f['usuario']] = $cfg['usuario'];
        if ($f['senha'] !== null) $dados[$f['senha']] = $cfg['senha'];
        $r = dna_http('POST', $f['acao'], http_build_query($dados), ['Content-Type: application/x-www-form-urlencoded',
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Referer: ' . $r['url']]);
    }
    if (parse_url($r['url'], PHP_URL_HOST) !== $hostRel) {
        $erro = dna_erro_tela($r['corpo']);
        falha('O DNA recusou o login' . ($erro ? ': ' . $erro : '. Confira usuário e senha no config.php.'), 422);
    }
    // abre a tela do relatório de propostas pagas: é aqui que o portal entrega o CSRF-TOKEN da sessão
    dna_http('GET', $cfg['relatorio'] . '/api/relatorio/proposta/pagas/?cacheBuster=' . round(microtime(true) * 1000), null, ['Referer: ' . $cfg['relatorio'] . '/']);
}
// "235.90" -> 235.9 · "1.235,90" -> 1235.9
function dna_num($v)
{
    $t = preg_replace('/[^\d,.\-]/', '', (string)$v);
    if (strpos($t, ',') !== false && strpos($t, '.') !== false) $t = strrpos($t, ',') > strrpos($t, '.') ? str_replace(['.', ','], ['', '.'], $t) : str_replace(',', '', $t);
    elseif (strpos($t, ',') !== false) $t = str_replace(',', '.', $t);
    return is_numeric($t) ? (float)$t : null;
}
function dna_data($v)
{
    return preg_match('/^(\d{2})\/(\d{2})\/(\d{4})(?:\s+(\d{2}:\d{2}(?::\d{2})?))?/', trim((string)$v), $m) ? "$m[3]-$m[2]-$m[1]" . (isset($m[4]) ? ' ' . $m[4] : '') : '';
}
// lê o CSV do "exportar" (mesmas colunas do arquivo baixado no portal) e devolve as linhas no formato do acumulado
function dna_ler_csv($txt)
{
    $txt = preg_replace('/^\xEF\xBB\xBF/', '', (string)$txt);
    if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
    $ls = preg_split('/\r\n|\n|\r/', trim($txt));
    if (count($ls) < 1) return [];
    $sep = substr_count($ls[0], ';') >= substr_count($ls[0], ',') ? ';' : ',';
    $sem = function ($t) { $t = mb_strtolower(trim($t)); return strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']); };
    $cab = array_map($sem, str_getcsv($ls[0], $sep));
    $ix = function ($n) use ($cab) { $k = array_search($n, $cab, true); return $k === false ? -1 : $k; };
    $c = ['pag' => $ix('pagamento'), 'dig' => $ix('digitacao'), 'prop' => $ix('proposta'), 'loja' => $ix('loja'), 'cons' => $ix('consultor'), 'grupo' => $ix('grupo'), 'prod' => $ix('produto'), 'orig' => $ix('origem'), 'valor' => $ix('valor')];
    if ($c['pag'] < 0 || $c['loja'] < 0 || $c['valor'] < 0) falha('O DNA devolveu o relatório num formato diferente do esperado (sem as colunas Pagamento, Loja e Valor).', 502);
    $out = [];
    foreach (array_slice($ls, 1) as $l) {
        if (trim($l) === '') continue;
        $r = str_getcsv($l, $sep);
        $x = function ($k) use ($r, $c) { return $c[$k] < 0 ? '' : trim((string)($r[$c[$k]] ?? '')); };
        $pag = dna_data($x('pag')); $v = dna_num($x('valor'));
        if ($pag === '' || $v === null) continue;
        $out[] = [substr($pag, 0, 10), dna_data($x('dig')), $x('prop'), $x('loja'), $x('cons'), $x('grupo'), $x('prod'), $x('orig'), round($v, 2)];
    }
    return $out;
}
// filtros do "relatório completo" da tela Propostas Digitadas (iguais aos que o portal manda), para um dia
function dna_filtros_digitadas($dia, $porStatus = false, $ate = null)
{
    $f = dna_filtros($dia, $ate ?: $dia, null);
    if ($porStatus) $f['filtroPorDataPropostaOuDataStatus'] = 2;   // opção "Status" da tela (última mudança no dia)
    // Crédito na Conta · Portal de Vendas help! · relatório completo
    $f['grupoProduto'] = 1; $f['origemProducao'] = ['id' => 1]; $f['visaoExportacao'] = 2; $f['login'] = null; $f['canalVenda'] = null;
    return $f;
}
// lê o CSV de Propostas Digitadas (relatório completo) e devolve as linhas da aba Digitadas do dia (sem nome, CPF e matrícula do cliente)
// Base DNA: relatório completo de Propostas Digitadas -> [proposta, implantação, cliente, cpf, matrícula, produto, loja, loja nome, usuário, situação, status, valor]
function dna_ler_base($txt)
{
    $txt = preg_replace('/^\xEF\xBB\xBF/', '', (string)$txt);
    if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
    $ls = preg_split('/\r\n|\n|\r/', trim($txt));
    if (count($ls) < 1 || trim($ls[0]) === '') return [];
    $sep = substr_count($ls[0], ';') >= substr_count($ls[0], ',') ? ';' : ',';
    $sem = function ($t) { $t = mb_strtolower(trim($t)); return strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']); };
    $cab = array_map($sem, str_getcsv($ls[0], $sep));
    $ix = function ($n) use ($cab) { $k = array_search($n, $cab, true); return $k === false ? -1 : $k; };
    $c = ['impl' => $ix('data implantacao'), 'prop' => $ix('proposta'), 'cli' => $ix('cliente'), 'cpf' => $ix('cpf'), 'mat' => $ix('matricula'), 'prod' => $ix('produto'),
        'loja' => $ix('loja'), 'lojaNome' => $ix('loja nome'), 'user' => $ix('usuario nome'), 'sit' => $ix('situacao'), 'st' => $ix('status'), 'liq' => $ix('valor liquido digitado'), 'grupo' => $ix('grupo produto'),
        'seg' => $ix('seguro digitado'), 'liqApr' => $ix('valor liquido aprovado'), 'segApr' => $ix('valor seguro aprovado')];
    if ($c['prop'] < 0 || $c['cpf'] < 0) falha('O arquivo não é o relatório completo de Propostas Digitadas (faltam as colunas Proposta e CPF).', 422);
    $out = [];
    foreach (array_slice($ls, 1) as $l) {
        if (trim($l) === '') continue;
        $r = str_getcsv($l, $sep);
        $x = function ($k) use ($r, $c) { return $c[$k] < 0 ? '' : trim((string)($r[$c[$k]] ?? '')); };
        $prop = preg_replace('/\D/', '', $x('prop'));
        if ($prop === '') continue;
        if ($c['grupo'] >= 0 && $x('grupo') !== '' && $sem($x('grupo')) !== 'credito na conta') continue;
        $cpf = preg_replace('/\D/', '', $x('cpf'));
        $cpf = $cpf === '' ? null : str_pad(substr($cpf, -11), 11, '0', STR_PAD_LEFT);
        // valor do contrato igual à fórmula da parcial: digitado = líquido digitado + seguro digitado; aprovado = líquido aprovado + seguro aprovado
        $liq = dna_num($x('liq')); $seg = dna_num($x('seg'));
        $v = $liq === null && $seg === null ? null : (float)$liq + (float)$seg;
        $la = dna_num($x('liqApr')); $sa = dna_num($x('segApr'));
        $va = $la === null && $sa === null ? null : (float)$la + (float)$sa;
        $out[] = [substr($prop, 0, 20), substr(dna_data($x('impl')), 0, 10) ?: null, corta_txt($x('cli'), 0, 150) ?: null, $cpf, corta_txt(preg_replace('/\s+/', '', $x('mat')), 0, 30) ?: null,
            corta_txt($x('prod'), 0, 100) ?: null, corta_txt(codigo_franquia($x('loja')) ?: $x('loja'), 0, 20) ?: null, corta_txt($x('lojaNome'), 0, 150) ?: null, corta_txt($x('user'), 0, 100) ?: null,
            corta_txt($x('sit'), 0, 60) ?: null, corta_txt($x('st'), 0, 80) ?: null, $v === null ? null : round($v, 2), $va === null ? null : round($va, 2)];
    }
    return $out;
}
// grava (ou atualiza) as propostas na Base DNA e registra o envio
function base_dna_gravar($linhas, $de, $ate, $origem, $uid)
{
    $pdo = db(); $agora = agora();
    $cols = 'proposta, data_implantacao, cliente, cpf, matricula, produto, loja, loja_nome, usuario, situacao, status, valor, valor_aprovado, atualizado_em';
    $sql = eh_mysql()
        ? "INSERT INTO dna_base ($cols) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE data_implantacao = VALUES(data_implantacao), cliente = VALUES(cliente), cpf = VALUES(cpf), matricula = VALUES(matricula), produto = VALUES(produto), loja = VALUES(loja), loja_nome = VALUES(loja_nome), usuario = VALUES(usuario), situacao = VALUES(situacao), status = VALUES(status), valor = VALUES(valor), valor_aprovado = VALUES(valor_aprovado), atualizado_em = VALUES(atualizado_em)"
        : "INSERT OR REPLACE INTO dna_base ($cols) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
    $st = $pdo->prepare($sql);
    $pdo->beginTransaction();
    foreach ($linhas as $l) $st->execute(array_merge($l, [$agora]));
    $pdo->prepare('INSERT INTO dna_base_envios (de, ate, linhas, origem, criado_em, criado_por) VALUES (?, ?, ?, ?, ?, ?)')->execute([$de, $ate, count($linhas), corta_txt((string)$origem, 0, 60), $agora, $uid]);
    $pdo->commit();
    // a cada envio: os contratos fechados com valor diferente passam a usar o valor do DNA
    $pdo->beginTransaction(); dna_sincronizar_valores(); $pdo->commit();
    try { fdna_sincronizar(); } catch (Throwable $e) { /* os contratos pelo DNA atualizam na próxima abertura da aba */ }
}
/* ---------- Contratos fechados pelo DNA (28/10/2026) ----------
   Toda proposta PAGA da Base DNA vira um contrato fechado, com a mesma divisão da Reconquista:
   1) o "Usuário Nome" do DNA é uma pessoa cadastrada → a fera é ela e a loja é a dela (inclusive as lojas Joy, que digitam no código da franquia-mãe);
   2) sem pessoa encontrada → a loja Joy, se o nome está na lista de feras dela (RQ_SATELITES); senão a loja do código da franquia no DNA (a franquia-mãe)
      — e fica "a atribuir" (o supervisor escolhe a fera).
   Se a fera já registrou o "Fechou" desse contrato (mesma ADE, ou mesmo CPF até 45 dias antes ou depois), o DNA só confirma: não aparece duas vezes.
   O que o supervisor atribuiu à mão não muda mais sozinho. A data é a do pagamento (acompanhamento das propostas) ou, sem ela, a da implantação. */
function fdna_sincronizar($forcarTudo = false)
{
    $pdo = db(); $perfis = todos_perfis(); $ctx = rq_ctx($perfis); $agora = agora();
    // incremental: só o que mudou desde a última vez (propostas da Base DNA, pagamentos e "Fechou" registrados ou desfeitos).
    // Tudo de novo só quando muda o cadastro de pessoas (alguém novo pode bater com um usuário do DNA) ou na primeira vez.
    $ant = json_decode((string)$pdo->query("SELECT valor FROM sistema WHERE chave = 'fdna_sync'")->fetchColumn(), true) ?: [];
    $sigP = md5(json_encode(array_map(function ($p) { return [$p['id'], $p['nome'], $p['nivel'], $p['loja_id'], $p['superior_id'], $p['ativo']]; }, $perfis)) . json_encode(db()->query('SELECT id, codigo, nome FROM lojas')->fetchAll(PDO::FETCH_NUM)));
    $desde = !$forcarTudo && !empty($ant['em']) && ($ant['sig'] ?? '') === $sigP ? date('Y-m-d H:i:s', strtotime($ant['em']) - 120) : null;
    $cands = array_values(array_filter($perfis, function ($p) { return in_array($p['nivel'], ['consultor', 'estagiario', 'supervisor', 'fera_consig'], true); }));
    usort($cands, function ($a, $b) { return (int)$b['ativo'] <=> (int)$a['ativo']; });   // ativos primeiro (homônimos)
    $cache = [];
    $pessoa = function ($nome) use (&$cache, $cands, $perfis) {
        $k = rq_norm($nome); if ($k === '') return null;
        if (array_key_exists($k, $cache)) return $cache[$k];
        foreach ($cands as $p) if (rq_mesmo_nome($p['nome'], $nome)) return $cache[$k] = [(int)$p['id'], loja_de((int)$p['id'], $perfis)];
        return $cache[$k] = null;
    };
    $joyIds = []; foreach ($ctx['sats'] as $sat) if ($sat['loja_id']) $joyIds[(int)$sat['loja_id']] = 1;
    $lojaCod = function ($cod) use ($ctx, $joyIds) { foreach ($ctx['porCod'][codigo_franquia((string)$cod)] ?? [] as $lj) if (!isset($joyIds[(int)$lj])) return (int)$lj; return null; };
    // os "Fechou" registrados pelas feras: pela ADE e pelo CPF
    $acAde = []; $acCpf = [];
    foreach ($pdo->query("SELECT id, cpf, ade, data_contato FROM acionamentos WHERE resultado = 'fechou'")->fetchAll() as $a) {
        $ade = preg_replace('/\D/', '', (string)$a['ade']); if ($ade !== '') $acAde[$ade] = (int)$a['id'];
        if ($a['cpf']) $acCpf[$a['cpf']][] = [(int)$a['id'], substr((string)$a['data_contato'], 0, 10)];
    }
    $ex = []; foreach ($pdo->query('SELECT proposta, origem, sig FROM fechados_dna')->fetchAll(PDO::FETCH_NUM) as $r) $ex[$r[0]] = [$r[1], $r[2]];
    $sql = 'SELECT d.proposta, d.cpf, d.cliente, d.produto, d.loja, d.loja_nome, d.usuario, d.situacao, d.valor, d.valor_aprovado, d.data_implantacao, e.paga_em FROM dna_base d LEFT JOIN dna_esteira e ON e.proposta = d.proposta';
    if ($desde) {
        $sql .= " WHERE d.atualizado_em >= ? OR e.atualizada_em >= ?
            OR d.proposta IN (SELECT proposta FROM fechados_dna WHERE acionamento_id IS NOT NULL AND acionamento_id NOT IN (SELECT id FROM acionamentos WHERE resultado = 'fechou'))
            OR d.cpf IN (SELECT cpf FROM acionamentos WHERE resultado = 'fechou' AND atualizado_em >= ?)";
        $q = $pdo->prepare($sql); $q->execute([$desde, $desde, $desde]);
    } else $q = $pdo->query($sql);
    $ins = $pdo->prepare('INSERT INTO fechados_dna (proposta, cpf, cliente, produto, valor, data, loja_id, loja_dna, usuario_dna, consultor_id, origem, acionamento_id, sig, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $updA = $pdo->prepare('UPDATE fechados_dna SET cpf = ?, cliente = ?, produto = ?, valor = ?, data = ?, loja_id = ?, loja_dna = ?, usuario_dna = ?, consultor_id = ?, acionamento_id = ?, sig = ?, atualizado_em = ? WHERE proposta = ?');
    $updM = $pdo->prepare('UPDATE fechados_dna SET cpf = ?, cliente = ?, produto = ?, valor = ?, data = ?, loja_dna = ?, usuario_dna = ?, acionamento_id = ?, sig = ?, atualizado_em = ? WHERE proposta = ?');
    $del = $pdo->prepare('DELETE FROM fechados_dna WHERE proposta = ?');
    $n = ['pagas' => 0, 'fera' => 0, 'a_atribuir' => 0, 'confirmadas' => 0];
    $pdo->beginTransaction();
    while ($d = $q->fetch(PDO::FETCH_ASSOC)) {   // linha a linha: não carrega a Base DNA inteira na memória
        $prop = (string)$d['proposta'];
        if (!esteira_paga((string)$d['situacao'])) { if (isset($ex[$prop])) $del->execute([$prop]); continue; }   // deixou de estar paga
        $data = substr((string)($d['paga_em'] ?: $d['data_implantacao']), 0, 10); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) continue;
        $n['pagas']++;
        // a fera já registrou o Fechou deste contrato?
        $ac = $acAde[preg_replace('/\D/', '', $prop)] ?? null;
        if ($ac === null && $d['cpf'] && isset($acCpf[$d['cpf']])) foreach ($acCpf[$d['cpf']] as [$aid, $adt]) if (abs(strtotime($adt) - strtotime($data)) <= 45 * 86400) { $ac = $aid; break; }
        if ($ac !== null) $n['confirmadas']++;
        $valor = $d['valor_aprovado'] !== null && (float)$d['valor_aprovado'] > 0 ? (float)$d['valor_aprovado'] : ($d['valor'] !== null ? (float)$d['valor'] : null);
        $lojaDna = trim(($d['loja'] ?? '') . ($d['loja_nome'] ? ' - ' . $d['loja_nome'] : ''), ' -') ?: null;
        if (($ex[$prop][0] ?? '') === 'manual') { $sg = md5(json_encode(['m', $d['cpf'], $d['cliente'], $d['produto'], $valor, $data, $lojaDna, $d['usuario'], $ac])); if ($sg !== $ex[$prop][1]) $updM->execute([$d['cpf'], $d['cliente'], $d['produto'], $valor, $data, $lojaDna, $d['usuario'], $ac, $sg, $agora, $prop]); continue; }
        $p = $pessoa((string)$d['usuario']);
        [$cid, $lj] = $p ? [$p[0], $p[1]] : [null, $lojaCod($d['loja'])];
        // sem cadastro, mas o nome está na lista de feras da loja Joy daquela franquia-mãe (a mesma da Reconquista): a loja é a Joy
        if (!$p) foreach ($ctx['sats'] as $sat) { if (!$sat['loja_id'] || $sat['mae'] !== codigo_franquia((string)$d['loja'])) continue; foreach ($sat['nomes'] as $nm) if (rq_mesmo_nome($nm, (string)$d['usuario'])) { $lj = (int)$sat['loja_id']; break 2; } }
        if ($cid) $n['fera']++; else $n['a_atribuir']++;
        $sg = md5(json_encode(['a', $d['cpf'], $d['cliente'], $d['produto'], $valor, $data, $lj, $lojaDna, $d['usuario'], $cid, $ac]));   // só grava o que mudou
        if (isset($ex[$prop])) { if ($sg !== $ex[$prop][1]) $updA->execute([$d['cpf'], $d['cliente'], $d['produto'], $valor, $data, $lj, $lojaDna, $d['usuario'], $cid, $ac, $sg, $agora, $prop]); }
        else $ins->execute([$prop, $d['cpf'], $d['cliente'], $d['produto'], $valor, $data, $lj, $lojaDna, $d['usuario'], $cid, 'auto', $ac, $sg, $agora]);
    }
    $pdo->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['fdna_sync']);
    $pdo->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['fdna_sync', json_encode(['em' => $agora, 'sig' => $sigP, 'tudo' => $desde === null] + $n)]);
    $pdo->commit();
    return $n;
}
// lojas em que a pessoa pode atribuir os contratos sem fera (null = todas)
function fdna_lojas($me, $perfis)
{
    if (ve_todas_regionais($me)) return null;
    if ($me['nivel'] === 'regional') return array_map('intval', db()->query('SELECT id FROM lojas WHERE regional_id = ' . (int)$me['id'])->fetchAll(PDO::FETCH_COLUMN));
    if ($me['nivel'] === 'supervisor') { $l = loja_de((int)$me['id'], $perfis); return $l ? [$l] : []; }
    return [];
}
function dna_ler_digitadas($txt)
{
    $txt = preg_replace('/^\xEF\xBB\xBF/', '', (string)$txt);
    if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
    $ls = preg_split('/\r\n|\n|\r/', trim($txt));
    if (count($ls) < 1 || trim($ls[0]) === '') return ['dia' => null, 'linhas' => []];
    $sep = substr_count($ls[0], ';') >= substr_count($ls[0], ',') ? ';' : ',';
    $sem = function ($t) { $t = mb_strtolower(trim($t)); return strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']); };
    $cab = array_map($sem, str_getcsv($ls[0], $sep));
    $ix = function ($n) use ($cab) { $k = array_search($n, $cab, true); return $k === false ? -1 : $k; };
    $c = ['impl' => $ix('data implantacao'), 'hora' => $ix('hora implantacao'), 'st' => $ix('data status'), 'prop' => $ix('proposta'), 'loja' => $ix('loja'), 'lojaNome' => $ix('loja nome'),
        'user' => $ix('usuario nome'), 'agr' => $ix('agrupamento'), 'sit' => $ix('situacao'), 'prod' => $ix('produto'), 'liqDig' => $ix('valor liquido digitado'), 'liqApr' => $ix('valor liquido aprovado'),
        'segDig' => $ix('seguro digitado'), 'segApr' => $ix('valor seguro aprovado'), 'grupo' => $ix('grupo produto'), 'sistema' => $ix('sistema de digitacao')];
    if ($c['impl'] < 0 || $c['loja'] < 0 || $c['agr'] < 0 || $c['liqDig'] < 0 || $c['liqApr'] < 0) falha('O DNA devolveu o relatório de propostas digitadas num formato diferente do esperado.', 502);
    $out = []; $dia = null;
    foreach (array_slice($ls, 1) as $l) {
        if (trim($l) === '') continue;
        $r = str_getcsv($l, $sep);
        $x = function ($k) use ($r, $c) { return $c[$k] < 0 ? '' : trim((string)($r[$c[$k]] ?? '')); };
        $n = function ($k) use ($x) { $v = dna_num($x($k)); return $v === null ? 0.0 : $v; };
        $impl = substr(dna_data($x('impl')), 0, 10);
        if ($impl === '') continue;
        // só Crédito na Conta digitado no Portal de Vendas help! (os mesmos filtros da tela do DNA)
        if ($c['grupo'] >= 0 && $sem($x('grupo')) !== 'credito na conta') continue;
        if ($c['sistema'] >= 0 && $x('sistema') !== '' && strpos($sem($x('sistema')), 'portal de vendas') === false) continue;
        $loja = codigo_franquia($x('loja')) ?: $x('loja');
        $out[] = [$impl, substr($x('hora'), 0, 8), substr(dna_data($x('st')), 0, 10), $x('prop'), $loja, $x('lojaNome'), $x('user'), $x('agr'), $x('sit'), $x('prod'),
            round($n('segDig') + $n('liqDig'), 2), round($n('segApr') + $n('liqApr'), 2)];
        if ($dia === null || $impl > $dia) $dia = $impl;
    }
    return ['dia' => $dia, 'linhas' => $out];
}
// exporta as Propostas Digitadas de um dia pelo robô (sessão já aberta)
function dna_extrair_digitadas($dia, $cfg, $porStatus = false, $ate = null)
{
    $csrf = dna_cookie('CSRF-TOKEN');
    if (!$csrf) falha('O DNA não abriu a sessão do relatório.', 502);
    $r = dna_http('POST', $cfg['relatorio'] . '/api/relatorio/proposta/exportar?cacheBuster=' . round(microtime(true) * 1000), json_encode(dna_filtros_digitadas($dia, $porStatus, $ate)),
        ['Content-Type: application/json;charset=UTF-8', 'X-Csrf-Token: ' . $csrf, 'Origin: ' . $cfg['relatorio'], 'Referer: ' . $cfg['relatorio'] . '/']);
    if ($r['codigo'] !== 200) falha('O DNA respondeu com erro ' . $r['codigo'] . ' ao exportar as propostas digitadas.', 502);
    return dna_ler_digitadas($r['corpo']);
}
// devolve as propostas pagas de um período: [pagamento AAAA-MM-DD, digitação, proposta, loja, consultor, grupo, produto, origem, valor]
function dna_extrair($de, $ate, $cfg)
{
    static $logado = false;
    if (!$logado) { dna_entrar($cfg); $logado = true; }
    $csrf = dna_cookie('CSRF-TOKEN');
    if (!$csrf) falha('O DNA não abriu a sessão do relatório (sem CSRF-TOKEN). Confira usuário e senha no config.php.', 502);
    $url = $cfg['relatorio'] . '/api/relatorio/proposta/pagas/exportar?cacheBuster=' . round(microtime(true) * 1000);
    $r = dna_http('POST', $url, json_encode(dna_filtros($de, $ate, $cfg['usuario'])), ['Content-Type: application/json;charset=UTF-8',
        'X-Csrf-Token: ' . $csrf, 'Origin: ' . $cfg['relatorio'], 'Referer: ' . $cfg['relatorio'] . '/']);
    if ($r['codigo'] === 401 || $r['codigo'] === 403) falha('O DNA recusou o acesso ao relatório (sessão expirada ou sem permissão).', 502);
    if ($r['codigo'] !== 200) falha('O DNA respondeu com erro ' . $r['codigo'] . ' ao exportar as propostas pagas.', 502);
    return dna_ler_csv($r['corpo']);
}
// junta as propostas novas com o acumulado guardado: nos dias consultados vale o que veio agora; mês novo começa do zero
function acumulado_mesclar($atual, $novas, $de, $ate, $rotulo = 'Robô DNA')
{
    $mes = substr($ate, 0, 7);
    $porProp = [];
    foreach ($novas as $l) if (substr($l[0], 0, 7) === $mes) $porProp[$l[2] !== '' ? $l[2] : ('#' . count($porProp))] = $l;
    $novas = array_values($porProp);
    $base = ($atual && ($atual['mes'] ?? '') === $mes && is_array($atual['linhas'] ?? null)) ? $atual['linhas'] : [];
    $mantidas = array_values(array_filter($base, function ($l) use ($de, $ate, $porProp) {
        return ($l[0] < $de || $l[0] > $ate) && !($l[2] !== '' && isset($porProp[$l[2]]));
    }));
    $linhas = array_merge($mantidas, $novas);
    usort($linhas, function ($a, $b) { return strcmp($a[0], $b[0]) ?: strcmp((string)$a[2], (string)$b[2]); });
    $arqs = $base ? ($atual['arquivos'] ?? []) : [];
    $arqs[] = $rotulo;
    return ['mes' => $mes, 'linhas' => $linhas, 'arquivos' => array_values(array_slice(array_unique($arqs), -20))];
}
// "56034 - HELP! - RJ - NITERÓI" -> "56034"; linha sem código (ex.: Total) -> null
// ===== Reconquista: lojas, lojas satélite (Joy) e quem vê o quê =====
// Lojas Joy são satélites de uma franquia-mãe (as adesões vêm do DNA com a franquia-mãe):
//  - "consultor": a adesão é da Joy quando o último consultor (coluna R) é um fera CADASTRADO na loja Joy (aba Usuários); o resto fica com a franquia-mãe.
//    Quem está cadastrado na franquia-mãe fica com as adesões na franquia-mãe (a Thamires Aranha Mota é exceção: é toda da Joy São Gonçalo).
//    'feras' = nomes que vão sempre para a loja Joy, mesmo sem cadastro nela (Elaine -> Joy Campo Grande).
//  - "compartilhada": a base aparece igual para a franquia-mãe e para a Joy; quando um fera faz o primeiro contato, a adesão passa a ser dele.
const RQ_SATELITES = [
    ['chave' => 'sao goncalo', 'nome' => 'Joy São Gonçalo', 'mae' => '56034', 'modo' => 'consultor', 'feras' => ['DEBORA', 'DOUGLAS', 'CAMILA', 'THAMIRES ARANHA MOTA', 'THAMIRES MOTA']],   // Débora, Douglas e Camila (só o primeiro nome: vale para qualquer sobrenome) e Thamires Aranha Mota: sempre da Joy São Gonçalo
    ['chave' => 'campo grande', 'nome' => 'Joy Campo Grande', 'mae' => '56677', 'modo' => 'consultor', 'feras' => ['ELAINE VIEIRA FERREIRA SOARES', 'ELAINE SOARES', 'ERIKA DO NASCIMENTO SANTANA DE FARIA', 'LUCIAN GUEDES DUTRA', 'RHAIARA BASILIO NASCIMENTO']],   // Elaine, Erika, Lucian (ex-fera) e Rhaiara: sempre da Joy Campo Grande
    // base dividida (09/10/2026): 'parte' = fatia da Joy (o resto fica com a franquia-mãe), distribuída por igual (mesma mistura de faixa e produto)
    ['chave' => 'barra do pirai', 'nome' => 'Joy Barra do Piraí', 'mae' => '55741', 'modo' => 'compartilhada', 'parte' => 0.40, 'feras' => []],   // Valença 60% · Joy Barra do Piraí 40%
    ['chave' => 'sao francisco', 'nome' => 'Joy São Francisco', 'mae' => '56002', 'modo' => 'compartilhada', 'parte' => 0.25, 'feras' => []],   // São Fidelis 75% · Joy São Francisco 25%
];
function rq_norm($t)
{
    $t = mb_strtolower(trim((string)$t));
    $t = strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
    return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', ' ', $t)));
}
// mesmo nome? (igual, ou primeiro nome igual e o último nome de um aparece no outro: "ELAINE SOARES" x "ELAINE VIEIRA FERREIRA SOARES")
function rq_mesmo_nome($a, $b)
{
    $a = rq_norm($a); $b = rq_norm($b);
    if ($a === '' || $b === '') return false;
    if ($a === $b) return true;
    $ta = explode(' ', $a); $tb = explode(' ', $b);
    if ($ta[0] !== $tb[0] || count($ta) < 2 || count($tb) < 2) return false;
    return in_array(end($ta), $tb, true) || in_array(end($tb), $ta, true);
}
// lojas do cadastro que são uma franquia do DNA com outro nome (sem depender do código cadastrado)
const RQ_LOJA_NOMES = [
    '56677' => ['rio de janeiro campo grande', 'rio de janeiro campo grade'],   // no DNA: "56677 - HELP! - RJ - RIO DE JANEIRO - CAMPO GRANDE NORTE"
];
// contexto (uma vez por pedido): lojas por código, lojas Joy encontradas e os nomes dos feras de cada Joy
function rq_ctx($perfis)
{
    static $ctx = null;
    if ($ctx !== null) return $ctx;
    $lojas = db()->query('SELECT id, nome, codigo, regional_id FROM lojas')->fetchAll();
    $sats = [];
    foreach (RQ_SATELITES as $sat) {
        $id = null;
        // a loja Joy: o nome tem "joy" e a cidade (ex.: "Joy Campo Grande")
        foreach ($lojas as $l) {
            $n = rq_norm($l['nome'] . ' ' . $l['codigo']);
            if (strpos($n, $sat['chave']) !== false && preg_match('/\bjoy\b/', $n)) { $id = (int)$l['id']; break; }
        }
        $nomes = $sat['feras'];
        if ($id) foreach ($perfis as $p) if (loja_de((int)$p['id'], $perfis) === $id) $nomes[] = $p['nome'];   // inclui ex-feras (desligados) da loja Joy
        $sats[] = $sat + ['loja_id' => $id, 'nomes' => $nomes];
    }
    $joyIds = array_filter(array_column($sats, 'loja_id'));
    $porCod = [];
    foreach ($lojas as $l) {
        if (in_array((int)$l['id'], $joyIds, true)) continue;
        $c = codigo_franquia((string)$l['codigo']);
        foreach (RQ_LOJA_NOMES as $cod => $nomes) if (in_array(rq_norm($l['nome']), $nomes, true)) $c = (string)$cod;   // o nome vale mais que o código cadastrado
        if ($c && !in_array((int)$l['id'], $porCod[$c] ?? [], true)) $porCod[$c][] = (int)$l['id'];
    }
    $lojaPessoa = []; foreach ($perfis as $p) $lojaPessoa[(int)$p['id']] = loja_de((int)$p['id'], $perfis);
    return $ctx = ['lojas' => $lojas, 'porCod' => $porCod, 'sats' => $sats, 'lojaPessoa' => $lojaPessoa];
}
// lojas (do cadastro) a que uma adesão pertence
function rq_lojas_adesao($row, $ctx)
{
    // base nova: a loja do consultor (loja_fixa) ou, sem consultor encontrado, livre para todas as lojas (sem loja)
    if (!empty($row['loja_fixa'])) return [(int)$row['loja_fixa']];
    if (!empty($row['livre'])) return [];
    $cod = codigo_franquia((string)$row['franquia']);
    $mae = $ctx['porCod'][$cod] ?? [];
    foreach ($ctx['sats'] as $sat) {
        if ($sat['mae'] !== $cod || !$sat['loja_id']) continue;
        if ($sat['modo'] === 'compartilhada') {
            // já dividida: só a Joy (loja_split = id da Joy) ou só a franquia-mãe (loja_split = 0); ainda sem divisão: as duas
            if (isset($row['loja_split']) && $row['loja_split'] !== null && $row['loja_split'] !== '') return (int)$row['loja_split'] === (int)$sat['loja_id'] ? [(int)$sat['loja_id']] : $mae;
            return array_values(array_unique(array_merge($mae, [$sat['loja_id']])));
        }
        foreach ($sat['nomes'] as $n) if (rq_mesmo_nome($n, $row['consultor'] ?? '')) return [$sat['loja_id']];   // fera da Joy: só a Joy
        // nomes da lista fixa (RQ_SATELITES) escritos só com o primeiro nome (ex.: 'DEBORA'): basta o primeiro nome do consultor ser igual
        $prim = explode(' ', rq_norm($row['consultor'] ?? ''))[0];
        foreach ($sat['feras'] as $n) { $n = rq_norm($n); if ($n !== '' && strpos($n, ' ') === false && $n === $prim) return [$sat['loja_id']]; }
    }
    return $mae;
}
// divide as bases compartilhadas (franquia-mãe + Joy) na proporção de RQ_SATELITES['parte'], por igual:
// cada adesão nova (ainda sem divisão) vai para o lado que está mais abaixo da sua fatia, dentro do mesmo grupo
// (elegível + status no DNA), e na ordem de faixa, produto e saldo — assim os dois lados ficam com a mesma mistura.
// A que já tem responsável fica no lado de quem pegou. A divisão fica gravada (loja_split): a base nova não embaralha de novo.
function rq_dividir_compartilhadas($perfis)
{
    $ctx = rq_ctx($perfis); $pdo = db();
    foreach ($ctx['sats'] as $sat) {
        if ($sat['modo'] !== 'compartilhada' || !$sat['loja_id'] || empty($sat['parte'])) continue;
        $joy = (int)$sat['loja_id']; $maes = $ctx['porCod'][$sat['mae']] ?? []; $parte = (float)$sat['parte'];
        $s = $pdo->prepare('SELECT adesao, franquia, status, elegivel, faixa, produto, saldo, responsavel_id, loja_split FROM reconquista WHERE franquia LIKE ?');
        $s->execute(['%' . $sat['mae'] . '%']);
        $rows = array_values(array_filter($s->fetchAll(), function ($r) use ($sat) { return codigo_franquia((string)$r['franquia']) === $sat['mae']; }));
        $pend = []; $cont = [];
        $g = function ($r) { return ($r['elegivel'] === null ? 1 : (int)$r['elegivel']) . '|' . mb_strtoupper(trim((string)$r['status'])); };
        foreach ($rows as $r) {
            if ($r['loja_split'] !== null && $r['loja_split'] !== '') { $k = $g($r); $cont[$k] = $cont[$k] ?? [0, 0]; $cont[$k][(int)$r['loja_split'] === $joy ? 0 : 1]++; }
            else $pend[] = $r;
        }
        if (!$pend) continue;
        $upd = $pdo->prepare('UPDATE reconquista SET loja_split = ? WHERE adesao = ?');
        $pdo->beginTransaction();
        // primeiro as que já têm dono: ficam no lado de quem pegou
        $resto = [];
        foreach ($pend as $r) {
            $lj = $r['responsavel_id'] !== null ? ($ctx['lojaPessoa'][(int)$r['responsavel_id']] ?? null) : null;
            $lado = $lj === $joy ? 0 : ($lj !== null && in_array($lj, $maes, true) ? 1 : null);
            if ($lado === null) { $resto[] = $r; continue; }
            $k = $g($r); $cont[$k] = $cont[$k] ?? [0, 0]; $cont[$k][$lado]++;
            $upd->execute([$lado === 0 ? $joy : 0, $r['adesao']]);
        }
        usort($resto, function ($a, $b) { return strcmp((string)$a['faixa'], (string)$b['faixa']) ?: strcmp((string)$a['produto'], (string)$b['produto']) ?: ((float)$b['saldo'] <=> (float)$a['saldo']) ?: strcmp((string)$a['adesao'], (string)$b['adesao']); });
        foreach ($resto as $r) {
            $k = $g($r); $c = $cont[$k] ?? [0, 0];
            $lado = $c[0] < round($parte * ($c[0] + $c[1] + 1)) ? 0 : 1;   // a Joy recebe enquanto está abaixo da fatia dela
            $c[$lado]++; $cont[$k] = $c;
            $upd->execute([$lado === 0 ? $joy : 0, $r['adesao']]);
        }
        $pdo->commit();
    }
}
// Meta da Reconquista passada pelo banco, por franquia (código do DNA). O superintendente/Master pode trocar na aba Reconquista › Metas do banco
// (fica na tabela sistema, chave rq_metas); sem isso vale esta (outubro/2026).
const RQ_METAS_PADRAO = ['mes' => '2026-10', 'metas' => [
    '56034' => 29, '55736' => 27, '55740' => 16, '56552' => 16, '55738' => 14, '57097' => 5, '55741' => 21, '56551' => 19, '56677' => 19,
    '56002' => 18, '56130' => 17, '55737' => 16, '55739' => 16, '55724' => 16, '56553' => 12, '56842' => 10, '57098' => 9, '56676' => 9,
    '56742' => 8, '56678' => 8, '57309' => 6, '57371' => 3, '57269' => 1,
]];
// adesões em Promessa no DNA que contam em "Viraram promessa" mesmo sem contato registrado (para a loja da coluna N, no_franquia).
// Só as desta lista (o superintendente/Master edita em Reconquista › Promessas confirmadas; fica na tabela sistema, chave rq_promessas).
const RQ_PROMESSAS_PADRAO = ['8828035', '9108710', '9292478', '10156532', '10296016', '9955210', '10459542', '10575747', '9106995', '9760293', '10222712', '10569344'];
/* ---------- Reconquista: checagem de promessas pela carteira do BI (27/10/2026) ----------
   O BI tem um relatório com todos os contratos da empresa (nu_matricula, co_adesao, anomes_referencia, status_cliente_atual…).
   No mês mais recente do arquivo, status_cliente_atual = PROMESSA, FDR E PROMESSA ou RECONQUISTA é a prova de que o cliente prometeu
   (o FDR que virou "FDR E PROMESSA" saiu do FDR). Essas adesões saem da lista de trabalho e contam em "Viraram promessa".
   O arquivo é grande (100 mil linhas): é lido em fluxo (XMLReader), sem carregar tudo na memória. */
const RQ_BI_PROMESSA = ['PROMESSA', 'FDR E PROMESSA', 'RECONQUISTA'];
// a promessa conta no mês da checagem em que foi validada a partir desta data; antes dela (inclusive as validadas em 03/11/2026, dia da mudança), pela data da promessa no BI
const RQ_BI_DATA_INICIO = '2026-11-04 00:00:00';
function rq_bi_check() { try { $s = db()->prepare('SELECT valor FROM sistema WHERE chave = ?'); $s->execute(['rq_bi_check']); $v = json_decode((string)$s->fetchColumn(), true); return is_array($v) ? $v : null; } catch (Throwable $e) { return null; } }
// 03/11/2026: quando cada adesão entrou como promessa pela checagem do BI (a primeira checagem em que apareceu): {adesao: 'AAAA-MM-DD HH:MM:SS'}.
// É a data que conta para a meta do mês (a promessa conta no mês em que entrou no sistema).
function rq_bi_entradas() { try { $s = db()->prepare('SELECT valor FROM sistema WHERE chave = ?'); $s->execute(['rq_bi_entradas']); $v = json_decode((string)$s->fetchColumn(), true); return is_array($v) ? $v : []; } catch (Throwable $e) { return []; } }
function rq_bi_check_ler($caminho)
{
    if (!class_exists('XMLReader') || !class_exists('ZipArchive')) falha('O servidor não tem as extensões XMLReader/ZIP do PHP ativas.', 500);
    $z = new ZipArchive(); if ($z->open($caminho) !== true) falha('Arquivo .xlsx inválido.');
    $alvo = 'xl/worksheets/sheet1.xml';
    $rels = $z->getFromName('xl/_rels/workbook.xml.rels');
    if ($rels && preg_match('/Target="\/?(?:xl\/)?(worksheets\/[^"]+)"/', $rels, $m)) $alvo = 'xl/' . $m[1];
    $z->close();
    $xr = new XMLReader();
    if (!$xr->open('zip://' . $caminho . '#' . $alvo, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) falha('Não consegui abrir a planilha.');
    $cab = null; $c = []; $achadas = []; $maxMes = 0; $linhas = 0;
    $serie = function ($v) { $v = trim((string)$v); if ($v === '') return null; if (is_numeric($v)) return date('Y-m-d', strtotime('1899-12-30 +' . (int)$v . ' days')); return sgp_data($v); };
    while ($xr->read()) {
        if ($xr->nodeType !== XMLReader::ELEMENT || $xr->localName !== 'row') continue;
        $no = $xr->expand(); if (!$no) continue;
        $vals = []; $i = 0;
        foreach ($no->childNodes as $cel) {
            if ($cel->nodeType !== XML_ELEMENT_NODE || $cel->localName !== 'c') continue;
            $ref = $cel->getAttribute('r');
            if ($ref !== '') { $l = preg_replace('/\d+/', '', $ref); $i = 0; for ($k = 0; $k < strlen($l); $k++) $i = $i * 26 + ord($l[$k]) - 64; $i--; }
            $vals[$i] = trim($cel->textContent); $i++;
        }
        if ($cab === null) {
            $cab = array_map(function ($v) { return rq_norm($v); }, $vals);
            foreach (['adesao' => 'co_adesao', 'mes' => 'anomes_referencia', 'atual' => 'status_cliente_atual', 'ant' => 'status_cliente_anterior', 'dtp' => 'dt_promessa', 'dtr' => 'dt_retorno'] as $k => $n) $c[$k] = array_search(rq_norm($n), $cab, true);
            if ($c['adesao'] === false || $c['atual'] === false || $c['mes'] === false) falha('Esta planilha não é a carteira do BI (faltam as colunas co_adesao, anomes_referencia e status_cliente_atual).');
            continue;
        }
        $linhas++;
        $mes = (int)($vals[$c['mes']] ?? 0); if ($mes > $maxMes) $maxMes = $mes;
        $st = mb_strtoupper(trim((string)($vals[$c['atual']] ?? '')));
        if (!in_array($st, RQ_BI_PROMESSA, true)) continue;
        $ad = preg_replace('/\D/', '', (string)($vals[$c['adesao']] ?? '')); if ($ad === '') continue;
        $achadas[$mes][$ad] = [$st, $c['dtp'] !== false ? $serie($vals[$c['dtp']] ?? '') : null, $c['dtr'] !== false ? $serie($vals[$c['dtr']] ?? '') : null, $c['ant'] !== false ? mb_strtoupper(trim((string)($vals[$c['ant']] ?? ''))) : null];
    }
    $xr->close();
    if (!$linhas) falha('A planilha veio vazia.');
    return ['mes' => $maxMes, 'linhas' => $linhas, 'itens' => $achadas[$maxMes] ?? []];
}
function rq_promessas()
{
    try { $s = db()->prepare('SELECT valor FROM sistema WHERE chave = ?'); $s->execute(['rq_promessas']); $v = $s->fetchColumn(); }
    catch (Throwable $e) { $v = false; }
    $l = $v !== false && $v !== null ? json_decode($v, true) : null;
    return is_array($l) ? array_values(array_map('strval', $l)) : RQ_PROMESSAS_PADRAO;
}
function rq_metas()
{
    try { $s = db()->prepare('SELECT valor FROM sistema WHERE chave = ?'); $s->execute(['rq_metas']); $v = $s->fetchColumn(); }
    catch (Throwable $e) { $v = false; }
    $m = $v ? json_decode($v, true) : null;
    return is_array($m) && isset($m['metas']) ? $m : RQ_METAS_PADRAO;
}
// meta de cada loja: a da franquia; quando a franquia tem loja Joy (São Gonçalo, Campo Grande, São Francisco, Barra do Piraí),
// a meta é dividida entre a franquia-mãe e a Joy na proporção dos clientes disponíveis (elegíveis "Sem reconquista") de cada uma
// (maiores restos, para a soma bater com a meta do banco). Loja não cadastrada: chave "f:código".
function rq_metas_lojas($rows, $ctx)
{
    $metas = rq_metas()['metas']; $disp = [];
    $codDeLoja = []; foreach ($ctx['porCod'] as $c => $ids) foreach ($ids as $i) $codDeLoja[(int)$i] = (string)$c;
    foreach ($ctx['sats'] as $sat) if ($sat['loja_id']) $codDeLoja[(int)$sat['loja_id']] = $sat['mae'];
    foreach ($rows as $r) {
        if (!in_array(mb_strtoupper(trim((string)$r['status'])), ['SEM RECONQUISTA', 'FDR'], true) || ($r['elegivel'] !== null && (int)$r['elegivel'] !== 1)) continue;
        if (!empty($r['bi']) && ($bj = is_string($r['bi']) ? $r['bi'] : json_encode($r['bi'])) && (preg_match('/"status_anterior"\s*:\s*"FDR E PROMESSA"/i', $bj) || (preg_match('/"prioridade"\s*:\s*"BAIXA/i', $bj) && mb_strtoupper(trim((string)$r['status'])) !== 'FDR'))) continue;   // fora da lista: FDR E PROMESSA (o BI não conta) e baixa prioridade
        $cod = codigo_franquia((string)$r['franquia']);
        if ($cod === '' && !empty($r['loja_fixa'])) $cod = $codDeLoja[(int)$r['loja_fixa']] ?? '';   // base nova: a franquia da loja do consultor
        if (!isset($metas[$cod])) continue;
        $ls = rq_lojas_adesao($r, $ctx); if (!$ls) $ls = ['f:' . $cod];
        foreach ($ls as $l) $disp[$cod][(string)$l] = ($disp[$cod][(string)$l] ?? 0) + 1 / count($ls);
    }
    $out = [];
    foreach ($metas as $cod => $meta) {
        $cod = (string)$cod; $meta = (int)$meta; if ($meta <= 0) continue;
        $d = $disp[$cod] ?? [];
        if (!$d) { $l = $ctx['porCod'][$cod][0] ?? null; $k = $l !== null ? (string)$l : 'f:' . $cod; $out[$k] = ($out[$k] ?? 0) + $meta; continue; }
        $tot = array_sum($d); $parte = []; $soma = 0;
        foreach ($d as $l => $n) { $x = $meta * $n / $tot; $parte[$l] = [(int)floor($x), $x - floor($x)]; $soma += (int)floor($x); }
        uasort($parte, function ($a, $b) { return $b[1] <=> $a[1]; });
        foreach ($parte as $l => &$p) { if ($soma < $meta) { $p[0]++; $soma++; } } unset($p);
        foreach ($parte as $l => $p) $out[(string)$l] = ($out[(string)$l] ?? 0) + $p[0];
    }
    return $out;
}
/* Base da Reconquista no formato do BI do Banco BMG (26/10/2026, forma definitiva): nu_matricula, co_adesao, flag_elegibilidade,
   status_cliente_anterior, status_cliente_atual (SEM RECONQUISTA ou FDR), flag_promessa_sem_retorno, gerentes, coordenador, supervisor,
   consultor, cashback, bancos, motivo impedido de operar, flag_atuacao, regra de pagamento e link.
   - Cada envio SOBRESCREVE a base: quem não veio sai da lista (os contatos, promessas e inserções continuam guardados e contando).
     Não guarda a base anterior (só o retrato da base atual, usado em "Repetidos").
   - As fases não se perdem: a chave é a adesão; se a adesão é nova mas o cliente já estava no sistema com outra chave (mesma matrícula
     ou mesmo CPF pela Base DNA), os contatos, as inserções manuais e o responsável passam para a adesão nova.
   - Loja: não vem franquia; sai do consultor (cadastro de pessoas), senão do supervisor, senão da loja que a adesão já tinha, senão da
     franquia em que o consultor aparecia na base antiga; sem nada disso, fica livre para todas as lojas.
   - FDR = deflator (a loja e o consultor perdem dinheiro): entra na lista de trabalho, com destaque e filtro próprio. */
function rq_gravar_base_bi($linhas, $arquivo, $uid, $perfis)
{
    $pdo = db(); $agora = agora(); $ctx = rq_ctx($perfis);
    $t = function ($v, $n) { $v = trim((string)($v ?? '')); return $v === '' ? null : corta_txt($v, 0, $n); };
    $existe = []; foreach ($pdo->query('SELECT adesao, matricula, franquia, loja_fixa, livre, responsavel_id, atribuido_em FROM reconquista')->fetchAll() as $x) $existe[$x['adesao']] = $x;
    $porMat = []; foreach ($existe as $ad => $x) if ($x['matricula']) $porMat[(string)$x['matricula']] = (string)$ad;
    $porCpf = [];
    foreach ($pdo->query("SELECT r.adesao, COALESCE(r.cpf, d.cpf, m.cpf) cpf FROM reconquista r LEFT JOIN dna_base d ON d.proposta = r.adesao LEFT JOIN dna_base m ON r.matricula IS NOT NULL AND m.matricula = r.matricula ORDER BY r.ativo, r.atualizado_em")->fetchAll() as $x)
        if ($x['cpf']) $porCpf[$x['cpf']] = $x['adesao'];
    // CPF das adesões novas pela Base DNA: poucas consultas em bloco (não uma por linha), para a gravação ser rápida
    $cpfAd = []; $cpfMat = []; $adsNovas = []; $matsNovas = [];
    foreach ($linhas as $l) { if (!is_array($l)) continue; $a0 = preg_replace('/[^0-9A-Za-z\-]/', '', (string)($l['adesao'] ?? '')); if ($a0 === '' || isset($existe[$a0])) continue; $adsNovas[] = $a0; $m0 = trim((string)($l['matricula'] ?? '')); if ($m0 !== '') $matsNovas[] = $m0; }
    foreach (array_chunk(array_values(array_unique($adsNovas)), 500) as $ch) { $q = $pdo->prepare('SELECT proposta, cpf FROM dna_base WHERE cpf IS NOT NULL AND proposta IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $q->execute($ch); foreach ($q->fetchAll() as $x) $cpfAd[(string)$x['proposta']] = $x['cpf']; $q = null; }
    foreach (array_chunk(array_values(array_unique($matsNovas)), 500) as $ch) { $q = $pdo->prepare('SELECT matricula, cpf FROM dna_base WHERE cpf IS NOT NULL AND matricula IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $q->execute($ch); foreach ($q->fetchAll() as $x) $cpfMat[(string)$x['matricula']] = $x['cpf']; $q = null; }
    $cpfDe = function ($ad, $mat) use ($cpfAd, $cpfMat) { return $cpfAd[(string)$ad] ?? ($mat !== null && $mat !== '' ? ($cpfMat[(string)$mat] ?? null) : null); };
    $franqCons = [];
    foreach ($pdo->query("SELECT consultor, franquia, COUNT(*) n FROM reconquista WHERE consultor IS NOT NULL AND franquia IS NOT NULL GROUP BY consultor, franquia ORDER BY n")->fetchAll() as $x) $franqCons[rq_norm($x['consultor'])] = $x['franquia'];
    $maes = []; foreach ($ctx['sats'] as $sat) if ($sat['modo'] === 'compartilhada') foreach ($ctx['porCod'][$sat['mae']] ?? [] as $lj) $maes[$lj] = $sat['mae'];
    // lojas Joy: só pelo consultor (26/10/2026) — o supervisor e a franquia nunca levam o cliente para uma loja Joy
    $lojasJoy = []; foreach ($ctx['sats'] as $sat) if ($sat['loja_id']) $lojasJoy[(int)$sat['loja_id']] = (string)$sat['mae'];   // loja Joy → código da franquia-mãe
    $maesCompart = []; foreach ($ctx['sats'] as $sat) if ($sat['modo'] === 'compartilhada') $maesCompart[$sat['mae']] = 1;
    $lojaPessoa = function ($nome, $joyOk) use ($perfis, $lojasJoy) {
        if (!$nome) return null;
        foreach ($perfis as $p) if (rq_mesmo_nome($p['nome'], $nome)) { $lj = loja_de((int)$p['id'], $perfis); if ($lj && ($joyOk || !isset($lojasJoy[(int)$lj]))) return [(int)$lj, null, 0]; }
        return null;
    };
    // loja (franquia) de cada proposta pela Base DNA: a adesão é o número da proposta; senão, a proposta mais recente da mesma matrícula
    $dnaAd = []; $dnaMat = [];
    $todasAds = []; $todasMats = [];
    foreach ($linhas as $l) { if (!is_array($l)) continue; $a0 = preg_replace('/[^0-9A-Za-z\-]/', '', (string)($l['adesao'] ?? '')); if ($a0 !== '') $todasAds[] = $a0; $m0 = trim((string)($l['matricula'] ?? '')); if ($m0 !== '') $todasMats[] = $m0; }
    foreach (array_chunk(array_values(array_unique($todasAds)), 500) as $ch) { $q = $pdo->prepare('SELECT proposta, loja, loja_nome FROM dna_base WHERE loja IS NOT NULL AND proposta IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $q->execute($ch); foreach ($q->fetchAll() as $x) $dnaAd[(string)$x['proposta']] = trim($x['loja'] . ' - ' . $x['loja_nome']); $q = null; }
    foreach (array_chunk(array_values(array_unique($todasMats)), 500) as $ch) { $q = $pdo->prepare('SELECT matricula, loja, loja_nome FROM dna_base WHERE loja IS NOT NULL AND matricula IN (' . implode(',', array_fill(0, count($ch), '?')) . ') ORDER BY data_implantacao'); $q->execute($ch); foreach ($q->fetchAll() as $x) $dnaMat[(string)$x['matricula']] = trim($x['loja'] . ' - ' . $x['loja_nome']); $q = null; }
    $joyOutra = 0;
    $origemLoja = ['consultor' => 0, 'base_dna' => 0, 'base_anterior' => 0, 'supervisor' => 0, 'consultor_base_antiga' => 0, 'livre' => 0];
    $campos = ['formato', 'matricula', 'status', 'elegivel', 'consultor', 'franquia', 'loja_fixa', 'livre', 'link', 'bi'];
    $ins = $pdo->prepare('INSERT INTO reconquista (adesao, ' . implode(', ', $campos) . ', loja_split, ativo, atualizado_em) VALUES (?' . str_repeat(', ?', count($campos)) . ', ?, 1, ?)');
    $upd = $pdo->prepare('UPDATE reconquista SET ' . implode(' = ?, ', $campos) . ' = ?, loja_split = ?, ativo = 1, atualizado_em = ? WHERE adesao = ?');
    $ativasAntes = array_flip($pdo->query('SELECT adesao FROM reconquista WHERE ativo = 1')->fetchAll(PDO::FETCH_COLUMN));
    $migC = $pdo->prepare('UPDATE reconquista_contatos SET adesao = ? WHERE adesao = ?');
    $migM = $pdo->prepare('UPDATE reconquista_manuais SET adesao = ? WHERE adesao = ?');
    $migR = $pdo->prepare('UPDATE reconquista SET responsavel_id = ?, atribuido_em = ? WHERE adesao = ?');
    // todas as adesões que vêm nesta base: uma adesão antiga que continua na base nunca perde as fases para outra
    $entrando = []; foreach ($linhas as $l) if (is_array($l)) { $a0 = preg_replace('/[^0-9A-Za-z\-]/', '', (string)($l['adesao'] ?? '')); if ($a0 !== '') $entrando[$a0] = 1; }
    $vistas = []; $snap = []; $dup = 0; $novas = 0; $migradas = 0; $livres = 0; $fdr = 0; $naoEleg = 0; $porStatus = [];
    $pdo->beginTransaction();
    $pdo->exec('UPDATE reconquista SET ativo = 0');   // a base nova sobrescreve: quem não vier sai da lista
    foreach ($linhas as $l) {
        if (!is_array($l)) continue;
        $ad = preg_replace('/[^0-9A-Za-z\-]/', '', (string)($l['adesao'] ?? ''));
        if ($ad === '') continue;
        if (isset($vistas[$ad])) { $dup++; continue; }
        $vistas[$ad] = 1;
        $mat = $t($l['matricula'] ?? null, 30);
        // fases: o cliente já estava no sistema com outra chave? leva os contatos, as inserções e o responsável para a adesão nova
        if (!isset($existe[$ad])) {
            $velha = ($mat && isset($porMat[$mat]) && (string)$porMat[$mat] !== (string)$ad) ? (string)$porMat[$mat] : null;
            if ($velha === null) { $c = $cpfDe($ad, $mat); if ($c && isset($porCpf[$c]) && (string)$porCpf[$c] !== (string)$ad) $velha = (string)$porCpf[$c]; }
            if ($velha !== null && !isset($entrando[$velha])) {
                $migC->execute([$ad, (string)$velha]);
                $migM->execute([$ad, (string)$velha]);
                $migrar = $existe[$velha];
                $migradas++;
            }
        }
        $cons = $t($l['consultor'] ?? null, 100); $sup = $t($l['supervisor'] ?? null, 100);
        // loja: 1) o consultor cadastrado (inclusive Joy); 2) a franquia da proposta na Base DNA; 3) a franquia que a adesão já tinha (base antiga do DNA);
        // 4) a da matrícula na Base DNA; 5) o supervisor cadastrado (nunca Joy); 6) a franquia do consultor na base antiga; senão, livre
        $frAnt = isset($existe[$ad]) && $existe[$ad]['franquia'] && !preg_match('/franquia da loja do consultor/', $existe[$ad]['franquia']) ? $existe[$ad]['franquia'] : (isset($migrar) && $migrar['franquia'] ? $migrar['franquia'] : null);
        $frContrato = $dnaAd[(string)$ad] ?? ($frAnt ?: ($mat && isset($dnaMat[(string)$mat]) ? $dnaMat[(string)$mat] : null));   // franquia do contrato, se conhecida
        $origem = 'consultor'; $loja = $lojaPessoa($cons, true);
        // exceção única: consultor da Joy Campo Grande com contrato de PARACAMBI → o cliente fica em Paracambi (as demais Joy seguem pelo consultor)
        if ($loja && ($lojasJoy[$loja[0]] ?? null) === '56677' && $frContrato && (codigo_franquia($frContrato) === '56676' || stripos(rq_norm($frContrato), 'paracambi') !== false)) { $loja = null; $joyOutra++; }
        if (!$loja && isset($dnaAd[(string)$ad])) { $loja = [null, $dnaAd[(string)$ad], 0]; $origem = 'base_dna'; }
        if (!$loja && $frAnt) { $loja = [null, $frAnt, 0]; $origem = 'base_anterior'; }
        if (!$loja && $mat && isset($dnaMat[(string)$mat])) { $loja = [null, $dnaMat[(string)$mat], 0]; $origem = 'base_dna'; }
        if (!$loja) { $loja = $lojaPessoa($sup, false); $origem = 'supervisor'; }
        if (!$loja && $cons && isset($franqCons[rq_norm($cons)])) { $loja = [null, $franqCons[rq_norm($cons)], 0]; $origem = 'consultor_base_antiga'; }
        if (!$loja) { $loja = [null, null, 1]; $livres++; $origem = 'livre'; }
        $origemLoja[$origem]++;
        [$lj, $fr, $livre] = $loja;
        // franquia-mãe de base compartilhada (São Fidelis, Valença): sem divisão por porcentagem — fica com a mãe (a Joy só pega pelo consultor)
        $split = ($lj === null && $fr && isset($maesCompart[codigo_franquia($fr)])) ? 0 : null;
        $status = mb_strtoupper(trim((string)($l['status'] ?? 'SEM RECONQUISTA'))) ?: 'SEM RECONQUISTA';
        if ($status === 'FDR') $fdr++;
        $eleg = empty($l['nao_elegivel']) ? 1 : 0; if (!$eleg) $naoEleg++;
        $porStatus[$status] = ($porStatus[$status] ?? 0) + 1;
        $link = $t($l['link'] ?? null, 500); if ($link !== null && !preg_match('#^https://#i', $link)) $link = null;
        $bi = array_filter(['status_anterior' => $t($l['status_anterior'] ?? null, 40), 'promessa_sem_retorno' => !empty($l['promessa_sem_retorno']) ? 1 : null, 'prioridade' => $t($l['prioridade'] ?? null, 40),
            'impedimento' => $t($l['impedimento'] ?? null, 200), 'banco_origem' => $t($l['banco_origem'] ?? null, 80), 'banco_destino' => $t($l['banco_destino'] ?? null, 80), 'regra_pagamento' => $t($l['regra_pagamento'] ?? null, 60),
            'cashback' => !empty($l['cashback']) ? 1 : null, 'cashback_pct' => is_numeric($l['cashback_pct'] ?? null) ? (float)$l['cashback_pct'] : null, 'cashback_parcela' => is_numeric($l['cashback_parcela'] ?? null) ? round((float)$l['cashback_parcela'], 2) : null,
            'cashback_primeira' => is_numeric($l['cashback_primeira'] ?? null) ? round((float)$l['cashback_primeira'], 2) : null, 'supervisor' => $sup, 'coordenador_loja' => $t($l['coordenador_loja'] ?? null, 100), 'gerente_loja' => $t($l['gerente_loja'] ?? null, 100)],
            function ($v) { return $v !== null; });
        $v = ['bi', $mat, $status, $eleg, $cons, $fr, $lj, $livre, $link, $bi ? json_encode($bi, JSON_UNESCAPED_UNICODE) : null];
        if (isset($existe[$ad])) $upd->execute(array_merge($v, [$split, $agora, $ad]));
        else {
            $ins->execute(array_merge([$ad], $v, [$split, $agora])); $novas++;
            if (isset($migrar) && $migrar['responsavel_id'] !== null) $migR->execute([(int)$migrar['responsavel_id'], $migrar['atribuido_em'], $ad]);
            $existe[$ad] = ['adesao' => $ad, 'matricula' => $mat, 'franquia' => $fr, 'loja_fixa' => $lj, 'livre' => $livre, 'responsavel_id' => null, 'atribuido_em' => null];
        }
        unset($migrar);
        $snap[] = [$ad, json_encode(['status' => $status, 'matricula' => $mat, 'elegivel' => $eleg], JSON_UNESCAPED_UNICODE)];
    }
    $sairam = count(array_diff_key($ativasAntes, $vistas));
    $resumo = ['total' => count($snap) - $naoEleg, 'nao_elegiveis' => $naoEleg, 'status' => $porStatus, 'novas' => count(array_diff_key($vistas, $ativasAntes)), 'sairam' => $sairam, 'formato' => 'bi', 'duplicados' => $dup, 'livres' => $livres, 'fdr' => $fdr, 'migradas' => $migradas, 'origem_loja' => $origemLoja + ['joy_outra_franquia' => $joyOutra]];
    // a base anterior não fica guardada: só o retrato da base atual
    $pdo->exec('DELETE FROM reconquista_historico');
    $pdo->prepare('INSERT INTO reconquista_envios (arquivo, linhas, resumo, criado_em, criado_por) VALUES (?, ?, ?, ?, ?)')->execute([$arquivo, count($snap), json_encode($resumo, JSON_UNESCAPED_UNICODE), $agora, $uid]);
    $envioId = (int)$pdo->lastInsertId();
    $h = $pdo->prepare('INSERT INTO reconquista_historico (envio_id, adesao, dados) VALUES (?, ?, ?)');
    foreach ($snap as [$a1, $j1]) $h->execute([$envioId, $a1, $j1]);
    $pdo->commit();
    return ['novas' => $resumo['novas'], 'atualizadas' => count($snap) - $resumo['novas'], 'sairam' => $sairam, 'duplicados' => $dup, 'livres' => $livres, 'fdr' => $fdr, 'migradas' => $migradas, 'origem_loja' => $origemLoja + ['joy_outra_franquia' => $joyOutra]];
}
/* Base nova da Reconquista (formato de 15/10/2026: CPF, telefones, endereço, Código Cliente, Link_Recon, Data Produção, consultor, PMT, liberado, saldo).
   - Um cliente por CPF: CPF repetido na planilha entra uma vez; CPF que já está no sistema (base antiga ou nova) reaproveita o registro,
     com o responsável e os contatos, e só atualiza os dados.
   - Loja: pelo consultor. Primeiro o cadastro de pessoas (a loja da pessoa); senão, a franquia em que o consultor aparecia na base antiga.
     Sem consultor (ou não encontrado): livre, disponível para todas as lojas até alguém pegar. Consultor de São Fidelis/Valença: entra na
     divisão 75/25 e 60/40 com a Joy (como antes).
   - A base nova SOMA à anterior (15/10/2026): quem estava na base anterior continua na lista para contato, com os contatos e o responsável.
     Também volta para a lista quem estava na última base do formato antigo (do DNA), caso um envio anterior tenha tirado. */
function rq_gravar_base_nova($linhas, $arquivo, $uid, $perfis)
{
    $pdo = db(); $agora = agora(); $ctx = rq_ctx($perfis);
    $t = function ($v, $n) { $v = trim((string)($v ?? '')); return $v === '' ? null : corta_txt($v, 0, $n); };
    $dt = function ($v) { $v = (string)($v ?? ''); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null; };
    $nu = function ($v) { return is_numeric($v) ? round((float)$v, 2) : null; };
    // CPF -> adesão já existente (coluna cpf da base nova ou CPF da Base DNA da base antiga)
    $porCpf = [];
    foreach ($pdo->query("SELECT r.adesao, COALESCE(r.cpf, d.cpf, m.cpf) cpf FROM reconquista r LEFT JOIN dna_base d ON d.proposta = r.adesao LEFT JOIN dna_base m ON r.matricula IS NOT NULL AND m.matricula = r.matricula ORDER BY r.ativo, r.atualizado_em")->fetchAll() as $x)
        if ($x['cpf']) $porCpf[$x['cpf']] = $x['adesao'];   // fica a mais recente/ativa
    $existe = array_flip($pdo->query('SELECT adesao FROM reconquista')->fetchAll(PDO::FETCH_COLUMN));
    $ativasAntes = array_flip($pdo->query('SELECT adesao FROM reconquista WHERE ativo = 1')->fetchAll(PDO::FETCH_COLUMN));
    // consultor -> loja: cadastro de pessoas; senão, a franquia mais comum dele na base antiga
    $franqCons = [];
    foreach ($pdo->query("SELECT consultor, franquia, COUNT(*) n FROM reconquista WHERE (formato IS NULL OR formato <> 'nova') AND consultor IS NOT NULL AND franquia IS NOT NULL GROUP BY consultor, franquia ORDER BY n")->fetchAll() as $x)
        $franqCons[rq_norm($x['consultor'])] = $x['franquia'];
    $maes = []; foreach ($ctx['sats'] as $sat) if ($sat['modo'] === 'compartilhada') foreach ($ctx['porCod'][$sat['mae']] ?? [] as $lj) $maes[$lj] = $sat['mae'];
    $lojaDoCons = function ($nome) use ($perfis, $franqCons, $ctx, $maes) {
        if (!$nome) return [null, null, 1];
        foreach ($perfis as $p) if (rq_mesmo_nome($p['nome'], $nome)) { $lj = loja_de((int)$p['id'], $perfis); if ($lj) {
            if (isset($maes[$lj])) return [null, $maes[$lj] . ' - (franquia da loja do consultor)', 0];   // São Fidelis / Valença: divisão com a Joy
            return [$lj, null, 0]; } }
        $fr = $franqCons[rq_norm($nome)] ?? null;
        return $fr ? [null, $fr, 0] : [null, null, 1];
    };
    $campos = ['formato', 'cpf', 'status', 'elegivel', 'consultor', 'cpf_consultor', 'franquia', 'loja_fixa', 'livre', 'telefones', 'email', 'nascimento', 'uf', 'cidade', 'bairro', 'endereco', 'link', 'dt_producao', 'pmt', 'liberado', 'saldo'];
    $ins = $pdo->prepare('INSERT INTO reconquista (adesao, ' . implode(', ', $campos) . ', ativo, atualizado_em) VALUES (?' . str_repeat(', ?', count($campos)) . ', 1, ?)');
    $upd = $pdo->prepare('UPDATE reconquista SET ' . implode(' = ?, ', $campos) . ' = ?, loja_split = CASE WHEN ? IS NULL THEN loja_split ELSE NULL END, ativo = 1, atualizado_em = ? WHERE adesao = ?');
    $vistosCpf = []; $vistas = []; $dup = 0; $semCpf = 0; $novas = 0; $snap = []; $livres = 0; $reaprov = 0;
    $pdo->beginTransaction();
    // quem estava na última base do formato antigo volta/continua ativo (a base nova não tira ninguém da lista)
    $ultAntiga = $pdo->query("SELECT id FROM reconquista_envios WHERE resumo NOT LIKE '%\"formato\":\"nova\"%' ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($ultAntiga) $pdo->prepare('UPDATE reconquista SET ativo = 1 WHERE ativo = 0 AND adesao IN (SELECT adesao FROM reconquista_historico WHERE envio_id = ?)')->execute([(int)$ultAntiga]);
    $ativasAntes = array_flip($pdo->query('SELECT adesao FROM reconquista WHERE ativo = 1')->fetchAll(PDO::FETCH_COLUMN));
    foreach ($linhas as $l) {
        if (!is_array($l)) continue;
        $cpf = preg_replace('/\D/', '', (string)($l['cpf'] ?? '')); if (strlen($cpf) > 0 && strlen($cpf) < 11) $cpf = str_pad($cpf, 11, '0', STR_PAD_LEFT);
        if (strlen($cpf) !== 11) { $semCpf++; continue; }
        if (isset($vistosCpf[$cpf])) { $dup++; continue; }   // duplicado na planilha: fica o primeiro
        $vistosCpf[$cpf] = 1;
        $cod = preg_replace('/[^0-9A-Za-z\-]/', '', (string)($l['codigo'] ?? ''));
        $ad = $porCpf[$cpf] ?? null;
        if ($ad !== null) $reaprov++;
        else { $ad = $cod !== '' && !isset($existe[$cod]) && !isset($vistas[$cod]) ? $cod : 'C' . $cpf; }
        if (isset($vistas[$ad])) { $dup++; continue; }
        $vistas[$ad] = 1;
        [$lj, $fr, $livre] = $lojaDoCons($t($l['consultor'] ?? null, 100));
        if ($livre) $livres++;
        $link = $t($l['link'] ?? null, 500); if ($link !== null && !preg_match('#^https://#i', $link)) $link = null;
        $tels = implode(' / ', array_values(array_unique(array_filter(array_map(function ($x) { $d = preg_replace('/\D/', '', (string)$x); return strlen($d) >= 10 && strlen($d) <= 11 ? $d : null; }, (array)($l['telefones'] ?? []))))));
        $v = ['nova', $cpf, 'SEM RECONQUISTA', 1, $t($l['consultor'] ?? null, 100), preg_replace('/\D/', '', (string)($l['cpf_consultor'] ?? '')) ?: null, $fr, $lj, $livre,
            $tels ?: null, $t($l['email'] ?? null, 150), $dt($l['nascimento'] ?? null), $t($l['uf'] ?? null, 2), $t($l['cidade'] ?? null, 80), $t($l['bairro'] ?? null, 80), $t($l['endereco'] ?? null, 200),
            $link, $dt($l['dt_producao'] ?? null), $nu($l['pmt'] ?? null), $nu($l['liberado'] ?? null), $nu($l['saldo'] ?? null)];
        if (isset($existe[$ad])) $upd->execute(array_merge($v, [$lj, $agora, $ad]));
        else { $ins->execute(array_merge([$ad], $v, [$agora])); $existe[$ad] = 1; $novas++; }
        $snap[] = [$ad, json_encode(array_combine($campos, $v), JSON_UNESCAPED_UNICODE)];
    }
    $sairam = 0; $mantidas = count(array_diff_key($ativasAntes, $vistas)); $novasNaLista = count(array_diff_key($vistas, $ativasAntes));
    $resumo = ['total' => count($snap), 'nao_elegiveis' => 0, 'status' => ['SEM RECONQUISTA' => count($snap)], 'novas' => $novasNaLista, 'sairam' => $sairam, 'formato' => 'nova', 'duplicados' => $dup, 'sem_cpf' => $semCpf, 'livres' => $livres, 'reaproveitados' => $reaprov, 'mantidas' => $mantidas];
    $pdo->prepare('INSERT INTO reconquista_envios (arquivo, linhas, resumo, criado_em, criado_por) VALUES (?, ?, ?, ?, ?)')->execute([$arquivo, count($snap), json_encode($resumo, JSON_UNESCAPED_UNICODE), $agora, $uid]);
    $envioId = (int)$pdo->lastInsertId();
    $h = $pdo->prepare('INSERT INTO reconquista_historico (envio_id, adesao, dados) VALUES (?, ?, ?)');
    foreach ($snap as [$a1, $j1]) $h->execute([$envioId, $a1, $j1]);
    $pdo->commit();
    return ['novas' => $novasNaLista, 'atualizadas' => count($snap) - $novasNaLista, 'sairam' => $sairam, 'duplicados' => $dup, 'sem_cpf' => $semCpf, 'livres' => $livres, 'reaproveitados' => $reaprov, 'mantidas' => $mantidas];
}
// a loja está numa base compartilhada (franquia-mãe + Joy)?
function rq_loja_compartilhada($lojaId, $ctx)
{
    foreach ($ctx['sats'] as $sat) {
        if ($sat['modo'] !== 'compartilhada' || !$sat['loja_id']) continue;
        if ($lojaId === $sat['loja_id'] || in_array($lojaId, $ctx['porCod'][$sat['mae']] ?? [], true)) return true;
    }
    return false;
}
// quem vê o quê: null = tudo (superintendente e Master); ['lojas' => ids] (regional e supervisor);
// ['fera' => id, 'lojas' => ids] (fera/estagiário: as ainda sem dono da loja dele e as que ele pegou; a que outro fera pegou some da lista)
// a aba Reconquista é de todos, menos o coordenador (liberada para supervisor e feras em 08/10/2026)
const RQ_NIVEL_MINIMO = 'consultor';
// para quem dá para transferir uma adesão: só cargos que já veem a aba (enquanto ela é só de regional para cima, só para regionais;
// quando for liberada para supervisor e feras, eles voltam a poder receber)
function rq_niveis_alvo() { return array_values(array_filter(['consultor', 'estagiario', 'supervisor', 'regional'], function ($n) { return nivel_n($n) >= nivel_n(RQ_NIVEL_MINIMO); })); }
function rq_escopo($me)
{
    if ($me['nivel'] === 'coordenador' || nivel_n($me['nivel']) < nivel_n(RQ_NIVEL_MINIMO)) falha('A Reconquista ainda não está liberada para o seu cargo.', 403);
    if ($me['nivel'] === 'qualidade' || nivel_n($me['nivel']) >= nivel_n('superintendente')) return null;   // coordenadora da qualidade: visão integral
    $perfis = todos_perfis(); $ctx = rq_ctx($perfis);
    if ($me['nivel'] === 'regional') return ['eu' => (int)$me['id'], 'lojas' => array_map('intval', array_column(array_filter($ctx['lojas'], function ($l) use ($me) { return (int)$l['regional_id'] === (int)$me['id']; }), 'id'))];
    if ($me['nivel'] === 'supervisor') { $lj = loja_de((int)$me['id'], $perfis); return ['eu' => (int)$me['id'], 'lojas' => $lj ? [$lj] : []]; }
    if (in_array($me['nivel'], ['consultor', 'estagiario'], true)) {
        $lj = loja_de((int)$me['id'], $perfis);
        return ['fera' => (int)$me['id'], 'lojas' => $lj ? [$lj] : []];   // a lista da loja dele (as sem dono) + as que ele pegou
    }
    falha('Sem acesso à Reconquista.', 403);
}
function rq_no_escopo($escopo, $row, $ctx)
{
    if ($escopo === null) return true;
    $resp = $row['responsavel_id'] ?? null;
    if (!empty($row['livre']) && $resp === null) return true;   // cliente sem loja: disponível para todas as lojas até alguém pegar
    if (isset($escopo['fera'])) {
        if ($resp !== null) return (int)$resp === $escopo['fera'];
        return (bool)array_intersect(rq_lojas_adesao($row, $ctx), $escopo['lojas']);
    }
    if (isset($escopo['eu']) && $resp !== null && (int)$resp === $escopo['eu']) return true;   // transferida para o próprio supervisor
    return (bool)array_intersect(rq_lojas_visiveis($row, $ctx), $escopo['lojas']);
}
// lojas que enxergam a adesão (supervisor e regional): as da adesão e, se foi transferida para alguém de outra loja, a loja dessa pessoa
function rq_lojas_visiveis($row, $ctx)
{
    $ls = rq_lojas_adesao($row, $ctx);
    $resp = $row['responsavel_id'] ?? null;
    if ($resp !== null && !empty($ctx['lojaPessoa'][(int)$resp])) $ls[] = $ctx['lojaPessoa'][(int)$resp];
    return $ls;
}
// loja de uma pessoa: a dela ou, se não tiver, a do superior (até chegar no regional), igual à tela
function loja_de($pid, $perfis)
{
    $por = []; foreach ($perfis as $p) $por[(int)$p['id']] = $p;
    $p = $por[(int)$pid] ?? null; $passos = 0;
    while ($p && $passos++ < 6) {
        if (!empty($p['loja_id'])) return (int)$p['loja_id'];
        if (nivel_n($p['nivel']) >= nivel_n('regional')) return null;
        $p = $p['superior_id'] !== null ? ($por[(int)$p['superior_id']] ?? null) : null;
    }
    return null;
}
// quem pode dividir as adesões: supervisor (da própria loja) e acima (regional nas lojas dele, superintendente e Master em todas)
function rq_pode_dividir($me) { return in_array($me['nivel'], ['supervisor', 'regional'], true) || nivel_n($me['nivel']) >= nivel_n('superintendente'); }
// a adesão já tem telefone? (de um contato anterior na Reconquista ou, pelo CPF da Base DNA, da carteira ou da Agenda)
// adesões ativas da base da Reconquista desse CPF (pela Base DNA: proposta = adesão, ou a mesma matrícula)
function rq_adesoes_do_cpf($cpf)
{
    $pdo = db();
    $s = $pdo->prepare('SELECT proposta, matricula FROM dna_base WHERE cpf = ?'); $s->execute([$cpf]);
    $props = []; $mats = [];
    foreach ($s->fetchAll() as $r) { $props[] = (string)$r['proposta']; if ($r['matricula']) $mats[] = (string)$r['matricula']; }
    $w = ['cpf = ?']; $p = [$cpf];   // base nova: o CPF está na própria linha
    if ($props) { $w[] = 'adesao IN (' . implode(',', array_fill(0, count($props), '?')) . ')'; $p = array_merge($p, $props); }
    if ($mats) { $w[] = 'matricula IN (' . implode(',', array_fill(0, count($mats), '?')) . ')'; $p = array_merge($p, $mats); }
    $s = $pdo->prepare('SELECT * FROM reconquista WHERE ativo = 1 AND (' . implode(' OR ', $w) . ") ORDER BY CASE WHEN status = 'SEM RECONQUISTA' THEN 0 ELSE 1 END, dt_saida DESC");
    $s->execute($p);
    return $s->fetchAll();
}
// cliente de uma adesão pela Base DNA: a proposta de mesmo número (ADE) ou, se não achar, a mais recente da matrícula
function rq_cliente_adesao($ad)
{
    $pdo = db();
    $s = $pdo->prepare('SELECT r.matricula, b.cpf, b.cliente FROM reconquista r LEFT JOIN dna_base b ON b.proposta = r.adesao WHERE r.adesao = ?'); $s->execute([$ad]);
    $r = $s->fetch(); if (!$r) return null;
    if (!$r['cpf'] && $r['matricula']) { $s = $pdo->prepare('SELECT cpf, cliente FROM dna_base WHERE matricula = ? ORDER BY data_implantacao DESC LIMIT 1'); $s->execute([$r['matricula']]); $m = $s->fetch(); if ($m) { $r['cpf'] = $m['cpf']; $r['cliente'] = $m['cliente']; } }
    return $r['cpf'] ? ['cpf' => $r['cpf'], 'nome' => $r['cliente']] : null;
}
function rq_tem_telefone($ad)
{
    $pdo = db();
    $s = $pdo->prepare("SELECT 1 FROM reconquista_contatos WHERE adesao = ? AND telefone IS NOT NULL AND telefone <> '' LIMIT 1"); $s->execute([$ad]);
    if ($s->fetchColumn()) return true;
    $cpf = rq_cliente_adesao($ad)['cpf'] ?? null;
    if (!$cpf) return false;
    $s = $pdo->prepare("SELECT 1 FROM carteira WHERE cpf = ? AND (COALESCE(telefone1, '') <> '' OR COALESCE(telefone2, '') <> '' OR COALESCE(telefone3, '') <> '') LIMIT 1"); $s->execute([$cpf]);
    if ($s->fetchColumn()) return true;
    $s = $pdo->prepare("SELECT 1 FROM acionamentos WHERE cpf = ? AND telefone IS NOT NULL AND telefone <> '' LIMIT 1"); $s->execute([$cpf]);
    return (bool)$s->fetchColumn();
}
// "56034 - HELP! - RJ - NITERÓI" -> "56034"; linha sem código (ex.: Total) -> null
/* ---------- Novo Consig (03/11/2026) ----------
   O BMG está levando a Super Conta ("Portabilidade do benefício para Bmg") para o Novo Consig. O favorito "★ Novo Consig" roda dentro do
   portal (com a pessoa logada), lê as Super Contas dos últimos dias (com o CPF de quem digitou e a data do "Proposta paga/concluída" do histórico)
   e guarda em nc_propostas. Elas entram, na hora de mostrar, no Acumulado CNC (pagas, no dia do pagamento), no Número mágico e nas
   Digitadas do dia, como "Super Conta BMG - INSS", com origem "Novo Consig". O nome de quem digitou vem de nc_digitadores (CPF → nome). */
const NC_ORIGEM = 'Novo Consig';
// digitadores das lojas Joy no Novo Consig (03/11/2026): o nome é o do cadastro das lojas Joy, para a venda ir para a Joy (e não para a franquia)
const NC_DIGITADORES_JOY = [
    '15093382760' => 'THAMIRES ARANHA MOTA',            // Joy São Gonçalo
    '10117176702' => 'LUIZ FELIPE DE SOUZA OLIVEIRA',   // Joy Barra do Piraí
    '10839959796' => 'ELAINE VIEIRA FERREIRA SOARES',   // Joy Campo Grande
    '17659200780' => 'KEMILLY ANDRADE RAMOS CHIAPANI',  // Joy São Francisco
];
function nc_nomes()
{
    static $m = null; if ($m !== null) return $m; $m = NC_DIGITADORES_JOY;
    try { foreach (db()->query('SELECT cpf, nome FROM nc_digitadores')->fetchAll() as $r) $m[(string)$r['cpf']] = $r['nome']; } catch (Throwable $e) { }
    return $m = array_replace($m, NC_DIGITADORES_JOY); // lojas Joy: sempre pelo CPF do digitador
}
// código da loja do Novo Consig = código da franquia no DNA (sem zeros à esquerda)
function nc_cod($v)
{
    $c = ltrim(preg_replace('/\D/', '', (string)$v), '0');
    return $c !== '' ? $c : (string)$v;
}
function nc_quem($cpf)
{
    $cpf = preg_replace('/\D/', '', (string)$cpf); if ($cpf === '') return 'Sem digitador';
    $n = nc_nomes()[$cpf] ?? null;
    return $n !== null && $n !== '' ? $n : 'CPF ' . substr($cpf, 0, 3) . '.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-' . substr($cpf, 9, 2);
}
// linhas do Acumulado CNC (formato do relatório de pagas do DNA) com as Super Contas pagas no Novo Consig no mês
function nc_linhas_acumulado($mes)
{
    try { $s = db()->prepare('SELECT * FROM nc_propostas WHERE pago_em >= ? AND pago_em < ? AND cod_situacao = 2'); $s->execute([$mes . '-01', date('Y-m-01', strtotime($mes . '-01 +1 month'))]); $rs = $s->fetchAll(); } catch (Throwable $e) { return []; }
    $out = [];
    foreach ($rs as $r) $out[] = [substr((string)$r['pago_em'], 0, 10), substr((string)$r['digitado_em'], 0, 10), (string)$r['ade'], nc_cod($r['loja']) . ' - ' . ($r['nome_loja'] ?: 'Novo Consig'), nc_quem($r['digitador_cpf']), 'Crédito na Conta', 'Super Conta BMG - INSS', NC_ORIGEM, round((float)$r['valor'], 2)];
    return $out;
}
// junta as linhas do Novo Consig num acumulado (sem repetir proposta); acumulado vazio do mês: cria
/* ---------- Joy São Francisco no Acumulado CNC (04/11/2026) ----------
   Na loja de São Francisco tudo é digitado no nome da supervisora (Kemilly), mas no relatório de pagas do BMG as propostas saem
   no nome de quem está na franquia-mãe (São Fidélis, 56002). Para cada proposta paga da franquia-mãe, o Joy 360 procura quem
   DIGITOU (Digitadas do dia / acompanhamento das digitadas e Base DNA); se foi a supervisora da Joy, a proposta vai para a Joy
   São Francisco (o consultor da linha passa a ser ela) e sai de São Fidélis. */
const ACUM_JOY_DIGITADOR = ['56002' => ['kemilly']];
function acum_joy_digitador($d)
{
    if (!$d || empty($d['linhas'])) return $d;
    $ades = [];
    foreach ($d['linhas'] as $i => $l) { $c = codigo_franquia((string)($l[3] ?? '')); if ($c && isset(ACUM_JOY_DIGITADOR[$c]) && ($l[7] ?? '') !== NC_ORIGEM) $ades[(string)$l[2]][] = $i; }
    if (!$ades) return $d;
    $dig = []; $pdo = db(); $ks = array_keys($ades);
    try {
        // digitadas do dia de hoje (ainda podem não estar no acompanhamento)
        $r0 = $pdo->query('SELECT dados FROM parcial_digitadas ORDER BY id DESC LIMIT 1')->fetchColumn();
        if ($r0) foreach ((json_decode($r0, true)['linhas'] ?? []) as $l) if (isset($ades[(string)($l[3] ?? '')]) && !empty($l[6])) $dig[(string)$l[3]] = (string)$l[6];
        foreach (array_chunk($ks, 400) as $ch) { $ph = implode(',', array_fill(0, count($ch), '?'));
            $q = $pdo->prepare("SELECT proposta, linha FROM dna_esteira WHERE proposta IN ($ph)"); $q->execute($ch);
            foreach ($q->fetchAll() as $r) { $l = json_decode((string)$r['linha'], true); if (is_array($l) && count($l) >= 12 && !empty($l[6]) && !isset($dig[(string)$r['proposta']])) $dig[(string)$r['proposta']] = (string)$l[6]; }
            $q = $pdo->prepare("SELECT proposta, usuario FROM dna_base WHERE proposta IN ($ph)"); $q->execute($ch);
            foreach ($q->fetchAll() as $r) if (!empty($r['usuario']) && !isset($dig[(string)$r['proposta']])) $dig[(string)$r['proposta']] = (string)$r['usuario']; }
    } catch (Throwable $e) { return $d; }
    foreach ($ades as $ade => $is) {
        $u = $dig[$ade] ?? null; if ($u === null) continue;
        $c = codigo_franquia((string)$d['linhas'][$is[0]][3]); $n = rq_norm($u); $joy = false;
        foreach (ACUM_JOY_DIGITADOR[$c] as $k) if (strpos($n, $k) !== false) $joy = true;
        if ($joy) foreach ($is as $i) $d['linhas'][$i][4] = mb_strtoupper(trim($u));
    }
    return $d;
}
function nc_mesclar_acum($d, $mes)
{
    $d = acum_joy_digitador($d);
    $nc = nc_linhas_acumulado($mes); if (!$nc) return $d;
    if (!$d) $d = ['mes' => $mes, 'linhas' => [], 'arquivos' => []];
    $tem = []; foreach ($d['linhas'] as $l) $tem[(string)$l[2]] = 1;
    foreach ($nc as $l) if (!isset($tem[$l[2]])) $d['linhas'][] = $l;
    usort($d['linhas'], function ($a, $b) { return strcmp($a[0], $b[0]) ?: strcmp((string)$a[2], (string)$b[2]); });
    $d['novo_consig'] = count($nc);
    return $d;
}
// linhas das Digitadas do dia (formato do relatório de propostas digitadas do DNA): digitadas no dia + pagas no dia (digitadas antes)
function nc_linhas_digitadas($dia)
{
    try { $s = db()->prepare('SELECT * FROM nc_propostas WHERE (digitado_em >= ? AND digitado_em < ?) OR (cod_situacao = 2 AND pago_em >= ? AND pago_em < ?)'); $f = date('Y-m-d', strtotime($dia . ' +1 day')); $s->execute([$dia, $f, $dia, $f]); $rs = $s->fetchAll(); } catch (Throwable $e) { return []; }
    $agr = [0 => 'Pendente', 1 => 'Analise', 2 => 'Paga', 3 => 'Cancelada'];
    $out = [];
    foreach ($rs as $r) { $cs = (int)$r['cod_situacao']; $pago = $cs === 2;
        $out[] = [substr((string)$r['digitado_em'], 0, 10), substr((string)$r['digitado_em'], 11, 8), substr((string)($pago ? $r['pago_em'] : ($r['status_em'] ?: $r['digitado_em'])), 0, 10), (string)$r['ade'], nc_cod($r['loja']), (string)($r['nome_loja'] ?: 'Novo Consig'),
            nc_quem($r['digitador_cpf']), $agr[$cs] ?? (string)$r['situacao'], trim(($r['situacao'] ?? '') . ' · ' . ($r['atividade'] ?? ''), ' ·') . ' (Novo Consig)', 'Super Conta BMG - INSS', round((float)$r['valor'], 2), $pago ? round((float)$r['valor'], 2) : 0.0]; }
    return $out;
}
/* ---------- Novo Consig: Consignado INSS / Privado e alertas (04/11/2026) ----------
   O favorito "★ Novo Consig" também traz o Consignado INSS (Empréstimo + Refinanciamento) e o Consignado Privado PAGOS (data do pagamento =
   última atividade da proposta paga) e os alertas ativos das propostas (ex.: "Anuência necessária após averbação": o cliente precisa aceitar
   no Meu INSS até uma data). Cada alerta avisa o Coordenador de consignado, o supervisor e os feras da loja e quem digitou. */
const NC_JOY_LOJA = ['15093382760' => 'sao goncalo', '10117176702' => 'barra do pirai', '10839959796' => 'campo grande', '17659200780' => 'sao francisco'];
const NC_PRODUTOS = ['inss' => 'Consignado INSS', 'privado' => 'Consignado Privado'];
function nc_joy_nome($cpf)
{
    $k = NC_JOY_LOJA[preg_replace('/\D/', '', (string)$cpf)] ?? null; if (!$k) return null;
    foreach (RQ_SATELITES as $sat) if ($sat['chave'] === $k) return $sat['nome'];
    return null;
}
// loja do Joy 360 de uma proposta do Novo Consig: loja Joy pelo CPF de quem digitou; senão, pelo código da loja (= código da franquia)
function nc_loja_id($loja, $cpf, $perfis)
{
    $ctx = rq_ctx($perfis);
    $k = NC_JOY_LOJA[preg_replace('/\D/', '', (string)$cpf)] ?? null;
    if ($k) foreach ($ctx['sats'] as $sat) if ($sat['chave'] === $k && $sat['loja_id']) return (int)$sat['loja_id'];
    $c = nc_cod($loja);
    return isset($ctx['porCod'][$c][0]) ? (int)$ctx['porCod'][$c][0] : null;
}
// quem recebe o aviso de um alerta: coordenador de consignado, supervisor e feras da loja, e quem digitou (quando tem login)
function nc_alerta_destinos($a, $perfis)
{
    $ids = []; $loja = nc_loja_id($a['loja'], $a['digitador_cpf'], $perfis);
    $quem = nc_quem($a['digitador_cpf']); $temNome = strpos($quem, 'CPF ') !== 0 && $quem !== 'Sem digitador';
    foreach ($perfis as $p) {
        if (empty($p['ativo'])) continue;
        $id = (int)$p['id'];
        if ($p['nivel'] === 'coordenador') $ids[$id] = 1;
        elseif ($loja && in_array($p['nivel'], ['supervisor', 'consultor', 'estagiario'], true) && loja_de($id, $perfis) === $loja) $ids[$id] = 1;
        if ($temNome && in_array($p['nivel'], ['consultor', 'estagiario', 'supervisor', 'fera_consig'], true) && rq_mesmo_nome($p['nome'], $quem)) $ids[$id] = 1;
    }
    return array_keys($ids);
}
// alertas ativos que esta pessoa vê (os dela; superintendente e Master veem todos), com "lido"
function nc_alertas_de($me, $perfis)
{
    try { $rs = db()->query('SELECT * FROM nc_alertas WHERE ativo = 1 ORDER BY COALESCE(prazo, visto_em), id')->fetchAll(); } catch (Throwable $e) { return []; }
    if (!$rs) return [];
    $todos = nivel_n($me['nivel']) >= nivel_n('superintendente'); $uid = (int)$me['id'];
    $lid = []; $s = db()->prepare('SELECT alerta_id FROM nc_alertas_lidos WHERE perfil_id = ?'); $s->execute([$uid]); foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $x) $lid[(int)$x] = 1;
    $out = [];
    foreach ($rs as $a) {
        $dest = nc_alerta_destinos($a, $perfis);
        if (!$todos && !in_array($uid, $dest, true)) continue;
        $lj = nc_loja_id($a['loja'], $a['digitador_cpf'], $perfis); $ljNome = null;
        if ($lj) { $s2 = db()->prepare('SELECT nome FROM lojas WHERE id = ?'); $s2->execute([$lj]); $ljNome = $s2->fetchColumn() ?: null; }
        $out[] = ['id' => (int)$a['id'], 'ade' => $a['ade'], 'titulo' => $a['titulo'], 'instrucao' => $a['instrucao'], 'prazo' => $a['prazo'], 'servico' => $a['servico'],
            'loja' => $a['loja'], 'nome_loja' => $a['nome_loja'], 'loja_joy360' => $ljNome, 'joy' => nc_joy_nome($a['digitador_cpf']), 'digitador' => nc_quem($a['digitador_cpf']),
            'criado_em' => $a['criado_em'], 'visto_em' => $a['visto_em'], 'lido' => isset($lid[(int)$a['id']]), 'meu' => in_array($uid, $dest, true)];
    }
    return $out;
}
// Seguros do Novo Consig → parcial de Seguros (04/11/2026): cada proposta vira uma linha no formato da exportação do BI
// [Franquia, Produto Seguro, Consultor, Digitado, Formalizado, Data Digitação]. Digitado = todas; Formalizado = status "Aprovado".
function nc_seguros_linhas($mes)
{
    $s = db()->prepare('SELECT * FROM nc_seguros WHERE digitado_em >= ? AND digitado_em < ?');
    $s->execute([$mes . '-01', date('Y-m-01', strtotime($mes . '-01 +1 month'))]);
    $soma = [];
    foreach ($s->fetchAll() as $r) {
        $k = (string)$r['loja'] . '|' . (string)$r['produto'] . '|' . nc_quem($r['digitador_cpf']) . '|' . substr((string)$r['digitado_em'], 0, 10);
        $soma[$k] = $soma[$k] ?? [0, 0]; $soma[$k][0]++; if (stripos((string)$r['status'], 'aprovad') !== false) $soma[$k][1]++;
    }
    $out = []; foreach ($soma as $k => [$d, $a]) { [$fr, $pr, $cons, $dia] = explode('|', $k, 4); $out[] = [$fr, $pr, $cons, $d, $a, $dia]; }
    return $out;
}
function nc_seguros_parcial($mes, $uid)
{
    $ls = nc_seguros_linhas($mes); if (!$ls) return ['digitado' => 0, 'aprovado' => 0];
    $perfis = todos_perfis();
    if ($mes < date('Y-m')) {
        $agg = []; foreach ($ls as [$fr, $pr, $cons, $d, $a]) { $k = "$fr|$pr|$cons"; $agg[$k] = $agg[$k] ?? [$fr, $pr, $cons, 0, 0]; $agg[$k][3] += $d; $agg[$k][4] += $a; }
        return sgp_gravar_fechamento(array_values($agg), $mes, 'Novo Consig', $uid, $perfis);
    }
    $r = sgp_gravar_mes_dias($ls, 'Novo Consig', $uid, $perfis);
    return ['digitado' => $r['digitado'], 'aprovado' => $r['aprovado']];
}
// grava as propostas pagas de Consignado INSS / Privado e os seguros vindos do Novo Consig (favorito e favorito de documentos)
function nc_dt($v) { $v = (string)$v; if (!preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}(:\d{2})?)/', $v, $m)) return null; $t = strtotime($v); return $t ? date('Y-m-d H:i:s', $t) : $m[1] . ' ' . $m[2]; }
function nc_salvar_consig($cs0)
{
    $nCons = 0;
                $upC = db()->prepare(eh_mysql()
                    ? 'INSERT INTO nc_consig (ade, produto, servico, loja, nome_loja, digitador_cpf, digitado_em, pago_em, valor, valor_bruto, atualizado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE produto=VALUES(produto), servico=VALUES(servico), loja=VALUES(loja), nome_loja=VALUES(nome_loja), digitador_cpf=COALESCE(VALUES(digitador_cpf), digitador_cpf), digitado_em=COALESCE(VALUES(digitado_em), digitado_em), pago_em=COALESCE(pago_em, VALUES(pago_em)), valor=VALUES(valor), valor_bruto=VALUES(valor_bruto), atualizado_em=VALUES(atualizado_em)'
                    : 'INSERT INTO nc_consig (ade, produto, servico, loja, nome_loja, digitador_cpf, digitado_em, pago_em, valor, valor_bruto, atualizado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT(ade) DO UPDATE SET produto=excluded.produto, servico=excluded.servico, loja=excluded.loja, nome_loja=excluded.nome_loja, digitador_cpf=COALESCE(excluded.digitador_cpf, digitador_cpf), digitado_em=COALESCE(excluded.digitado_em, digitado_em), pago_em=COALESCE(pago_em, excluded.pago_em), valor=excluded.valor, valor_bruto=excluded.valor_bruto, atualizado_em=excluded.atualizado_em');
                foreach (array_slice($cs0, 0, 20000) as $c0) {
                    if (!is_array($c0)) continue; $c0 = array_values($c0);
                    $ade = preg_replace('/\D/', '', (string)($c0[0] ?? '')); $prod = (string)($c0[1] ?? ''); $pg = nc_dt($c0[7] ?? '');
                    if ($ade === '' || strlen($ade) > 20 || !isset(NC_PRODUTOS[$prod]) || !$pg) continue;
                    $cpfD = preg_replace('/\D/', '', (string)($c0[5] ?? ''));
                    $upC->execute([$ade, $prod, corta_txt((string)($c0[2] ?? ''), 0, 60), corta_txt((string)($c0[3] ?? ''), 0, 10), corta_txt((string)($c0[4] ?? ''), 0, 150), strlen($cpfD) === 11 ? $cpfD : null,
                        nc_dt($c0[6] ?? ''), $pg, is_numeric($c0[8] ?? null) ? round((float)$c0[8], 2) : null, is_numeric($c0[9] ?? null) ? round((float)$c0[9], 2) : null, agora()]);
                    $nCons++;
                }
    return $nCons;
}
function nc_salvar_seguros($sg0)
{
    $nSg = 0;
                $upS = db()->prepare(eh_mysql()
                    ? 'INSERT INTO nc_seguros (proposta, loja, produto, status, digitado_em, digitador_cpf, atualizado_em) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE loja=VALUES(loja), produto=VALUES(produto), status=VALUES(status), digitado_em=COALESCE(VALUES(digitado_em), digitado_em), digitador_cpf=COALESCE(VALUES(digitador_cpf), digitador_cpf), atualizado_em=VALUES(atualizado_em)'
                    : 'INSERT INTO nc_seguros (proposta, loja, produto, status, digitado_em, digitador_cpf, atualizado_em) VALUES (?,?,?,?,?,?,?) ON CONFLICT(proposta) DO UPDATE SET loja=excluded.loja, produto=excluded.produto, status=excluded.status, digitado_em=COALESCE(excluded.digitado_em, digitado_em), digitador_cpf=COALESCE(excluded.digitador_cpf, digitador_cpf), atualizado_em=excluded.atualizado_em');
                foreach (array_slice($sg0, 0, 20000) as $x) {
                    if (!is_array($x)) continue; $x = array_values($x);
                    $pr = preg_replace('/\D/', '', (string)($x[0] ?? '')); if ($pr === '' || strlen($pr) > 20) continue;
                    $cpfD = preg_replace('/\D/', '', (string)($x[5] ?? ''));
                    $upS->execute([$pr, corta_txt(trim((string)($x[1] ?? '')), 0, 150), corta_txt(trim((string)($x[2] ?? '')), 0, 80), corta_txt(trim((string)($x[3] ?? '')), 0, 40), nc_dt($x[4] ?? ''), strlen($cpfD) === 11 ? $cpfD : null, agora()]);
                    $nSg++;
                }
    return $nSg;
}
function nc_ades() { try { return array_flip(array_map('strval', db()->query('SELECT ade FROM nc_propostas')->fetchAll(PDO::FETCH_COLUMN))); } catch (Throwable $e) { return []; } }
function codigo_franquia($v)
{
    return preg_match('/^\s*(\d{3,})/', (string)$v, $m) ? $m[1] : null;
}
// parciais que aparecem no sino de notificações
const PARCIAIS_NOTIF = ['mix' => 'parcial_mix', 'desafio' => 'parcial_desafio', 'cnc' => 'parcial_cnc', 'magico' => 'parcial_magico'];
function notificacoes_parciais()
{
    $out = [];
    foreach (PARCIAIS_NOTIF as $t => $tab) {
        $v = db()->query("SELECT criado_em FROM $tab ORDER BY id DESC LIMIT 1")->fetchColumn();
        $out[$t] = $v ? str_replace(' ', 'T', (string)$v) : null;
    }
    return $out;
}
function notif_lidas($uid)
{
    $s = db()->prepare('SELECT notif_lidas FROM perfis WHERE id = ?');
    $s->execute([(int)$uid]);
    $l = json_decode((string)$s->fetchColumn(), true);
    return is_array($l) ? $l : [];
}
/* ---------- Acompanhamento de propostas (27/10/2026) ----------
   O DNA nem sempre marca o dia certo em que a proposta foi paga (a Data Status muda depois ou vem com outro dia).
   O Joy 360 guarda cada proposta Crédito na Conta que aparece nas extrações (Digitadas do dia, acompanhamento dos últimos 30 dias
   e Propostas Pagas do mês) e anota ele mesmo QUANDO viu a proposta paga pela primeira vez. A aprovação do dia passa a usar esse dia.
   Regra do dia do pagamento: se a proposta já tinha sido vista não paga, vale o dia em que o Joy 360 a viu paga (ou a Data Status do DNA,
   quando ela cai entre a última vez que estava não paga e hoje); se já apareceu paga na primeira vez, vale a data do DNA. Uma vez paga, fica paga
   (mudança de status depois não tira o pagamento); o superintendente/Master pode corrigir o dia na tela. */
function esteira_paga($agr) { return in_array(rq_norm((string)$agr), ['paga', 'aprovada'], true); }
function esteira_atualizar($digitadas, $pagas = [])
{
    $agora = agora(); $hoje = date('Y-m-d'); $pdo = db();
    $props = [];
    foreach ($digitadas as $l) if (($l[3] ?? '') !== '') $props[(string)$l[3]] = 1;
    foreach ($pagas as $l) if (($l[2] ?? '') !== '') $props[(string)$l[2]] = 1;
    if (!$props) return;
    $ex = [];
    foreach (array_chunk(array_keys($props), 400) as $ch) {
        $s = $pdo->prepare('SELECT proposta, agr, paga_em, paga_origem, ultima_nao_paga, valor_pago FROM dna_esteira WHERE proposta IN (' . implode(',', array_fill(0, count($ch), '?')) . ')');
        $s->execute($ch); foreach ($s->fetchAll() as $r) $ex[(string)$r['proposta']] = $r;
    }
    $ins = $pdo->prepare('INSERT INTO dna_esteira (proposta, linha, digitada_em, agr, paga_em, paga_origem, valor_pago, ultima_nao_paga, primeira_vista, atualizada_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $upd = $pdo->prepare('UPDATE dna_esteira SET linha = ?, agr = ?, paga_em = ?, paga_origem = ?, valor_pago = ?, atualizada_em = ? WHERE proposta = ?');
    $diaPago = function ($e, $ds) use ($hoje) {   // [dia, origem]
        $u = $e && $e['ultima_nao_paga'] ? substr((string)$e['ultima_nao_paga'], 0, 10) : null;
        if ($u) return [preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$ds) && $ds >= $u && $ds <= $hoje ? $ds : $hoje, 'acompanhamento'];
        return [preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$ds) && $ds <= $hoje ? $ds : $hoje, 'dna'];
    };
    $naoPagas = [];
    $pdo->beginTransaction();
    try {
        foreach ($digitadas as $l) {
            $p = (string)($l[3] ?? ''); if ($p === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$l[0])) continue;
            $e = $ex[$p] ?? null; $pago = esteira_paga($l[7] ?? '');
            $lj = json_encode(array_values($l), JSON_UNESCAPED_UNICODE);
            if (!$e) {
                [$pg, $org] = $pago ? $diaPago(null, $l[2] ?: $l[0]) : [null, null];
                $ins->execute([$p, $lj, $l[0], corta_txt((string)$l[7], 0, 40), $pg, $org, $pago ? (float)$l[11] : null, $pago ? null : $agora, $agora, $agora]);
                $ex[$p] = ['proposta' => $p, 'agr' => $l[7], 'paga_em' => $pg, 'paga_origem' => $org, 'ultima_nao_paga' => $pago ? null : $agora, 'valor_pago' => $pago ? (float)$l[11] : null];
                continue;
            }
            $pg = $e['paga_em']; $org = $e['paga_origem']; $vp = $e['valor_pago'];
            if ($pago && !$pg) { [$pg, $org] = $diaPago($e, $l[2] ?: null); $vp = (float)$l[11]; }
            elseif ($pago && $pg && (float)$l[11] > 0) $vp = (float)$l[11];
            if (!$pago && !$pg) $naoPagas[] = $p;
            $upd->execute([$lj, corta_txt((string)$l[7], 0, 40), $pg, $org, $vp, $agora, $p]);
            $ex[$p]['paga_em'] = $pg;
        }
        // Propostas Pagas do mês: estar nesta lista já quer dizer paga
        foreach ($pagas as $l) {
            $p = (string)($l[2] ?? ''); if ($p === '') continue;
            $e = $ex[$p] ?? null; $pag = (string)($l[0] ?? ''); $dig = substr((string)($l[1] ?? ''), 0, 10);
            if (!$e) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dig)) $dig = $pag;
                [$pg, $org] = $diaPago(null, $pag);
                $linha = [$dig, '', $pag, $p, codigo_franquia((string)$l[3]) ?: (string)$l[3], (string)$l[3], (string)$l[4], 'Paga', 'Paga', (string)($l[6] ?? ''), (float)$l[8], (float)$l[8]];
                $ins->execute([$p, json_encode($linha, JSON_UNESCAPED_UNICODE), $dig, 'Paga', $pg, $org, (float)$l[8], null, $agora, $agora]);
                $ex[$p] = ['paga_em' => $pg];
            } elseif (!$e['paga_em']) {
                [$pg, $org] = $diaPago($e, $pag);
                $pdo->prepare('UPDATE dna_esteira SET paga_em = ?, paga_origem = ?, valor_pago = COALESCE(valor_pago, ?), atualizada_em = ? WHERE proposta = ?')->execute([$pg, $org, (float)$l[8], $agora, $p]);
                $ex[$p]['paga_em'] = $pg;
            }
        }
        foreach (array_chunk($naoPagas, 400) as $ch)
            $pdo->prepare('UPDATE dna_esteira SET ultima_nao_paga = ? WHERE proposta IN (' . implode(',', array_fill(0, count($ch), '?')) . ')')->execute(array_merge([$agora], $ch));
        $pdo->prepare('DELETE FROM dna_esteira WHERE digitada_em < ?')->execute([date('Y-m-d', strtotime('-150 days'))]);   // não acumula para sempre
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('Joy 360 (acompanhamento de propostas): ' . $e->getMessage()); }
}
// aplica o acompanhamento nas Digitadas do dia: o dia do pagamento passa a ser o do acompanhamento, e entram as pagas no dia
// que foram digitadas em outro dia e não vieram nas extrações do DNA
function esteira_aplicar($d)
{
    if (!is_array($d) || empty($d['dia']) || empty($d['linhas'])) return $d;
    try { if (!(int)db()->query('SELECT COUNT(*) FROM dna_esteira')->fetchColumn()) return $d; } catch (Throwable $e) { return $d; }
    $dia = $d['dia']; $pdo = db(); $ajust = 0; $extras = []; $tem = [];
    $props = array_values(array_filter(array_map(function ($l) { return (string)($l[3] ?? ''); }, $d['linhas'])));
    $map = [];
    foreach (array_chunk($props, 400) as $ch) { $s = $pdo->prepare('SELECT proposta, paga_em, valor_pago FROM dna_esteira WHERE paga_em IS NOT NULL AND proposta IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $s->execute($ch); foreach ($s->fetchAll() as $r) $map[(string)$r['proposta']] = $r; }
    foreach ($d['linhas'] as &$l) {
        $p = (string)($l[3] ?? ''); $tem[$p] = 1; $r = $map[$p] ?? null; if (!$r) continue;
        $antes = [$l[2], $l[7]];
        if ($l[0] !== $r['paga_em']) $l[2] = $r['paga_em'];   // digitada em outro dia: vale o dia do pagamento do acompanhamento
        if (!esteira_paga($l[7])) { $l[7] = 'Paga'; if ((float)$l[11] <= 0 && $r['valor_pago'] !== null) $l[11] = (float)$r['valor_pago']; }
        if ($antes !== [$l[2], $l[7]]) $ajust++;
    }
    unset($l);
    $s = $pdo->prepare('SELECT proposta, linha, paga_em, valor_pago FROM dna_esteira WHERE paga_em = ? AND digitada_em < ?'); $s->execute([$dia, $dia]);
    foreach ($s->fetchAll() as $r) {
        if (isset($tem[(string)$r['proposta']])) continue;
        $l = json_decode($r['linha'], true); if (!is_array($l) || count($l) < 12) continue;
        $l[2] = $dia; $l[7] = 'Paga'; if ($r['valor_pago'] !== null) $l[11] = (float)$r['valor_pago'];
        $d['linhas'][] = $l; $extras[] = (string)$r['proposta'];
    }
    $d['esteira'] = ['ativa' => true, 'extras' => $extras, 'ajustadas' => $ajust];
    return $d;
}
/* ---------- Extração: virada de mês do Acumulado CNC e do Número mágico (30/10/2026) ----------
   O mês atual fica nas tabelas parcial_acumulado / parcial_nm; ao começar outro mês, o anterior vai para extr_meses (dá para ver e reabrir).
   Chegou extração ou planejamento de outro mês (ex.: o robô no dia 1º)? O mês anterior é guardado sozinho antes de ser substituído. */
const EXTR_TIPOS = ['acumulado' => 'parcial_acumulado', 'nm' => 'parcial_nm'];
function extr_mes_de($row)
{
    if (!$row) return null;
    $d = json_decode($row['dados'], true) ?: [];
    return preg_match('/^\d{4}-\d{2}$/', (string)($d['mes'] ?? '')) ? $d['mes'] : substr((string)$row['criado_em'], 0, 7);
}
function extr_arquivar($tipo, $uid)
{
    $row = db()->query('SELECT * FROM ' . EXTR_TIPOS[$tipo] . ' ORDER BY id DESC LIMIT 1')->fetch();
    if (!$row) return null;
    $mes = extr_mes_de($row);
    db()->prepare('DELETE FROM extr_meses WHERE tipo = ? AND mes = ?')->execute([$tipo, $mes]);
    db()->prepare('INSERT INTO extr_meses (tipo, mes, dados, arquivo, atualizado_em, fechado_em, fechado_por) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$tipo, $mes, $row['dados'], $row['arquivo'], $row['criado_em'], agora(), $uid]);
    return $mes;
}
function extr_mes_atual($tipo)
{
    $row = db()->query('SELECT dados, criado_em FROM ' . EXTR_TIPOS[$tipo] . ' ORDER BY id DESC LIMIT 1')->fetch();
    if ($row) return extr_mes_de($row);
    $s = db()->prepare('SELECT valor FROM sistema WHERE chave = ?'); $s->execute(['extr_mes_' . $tipo]); $v = (string)$s->fetchColumn();
    return preg_match('/^\d{4}-\d{2}$/', $v) ? $v : date('Y-m');
}
/* 03/11/2026: extração de um mês que já fechou (ex.: em novembro, buscar outubro inteiro para fechar o Número mágico).
   O mês atual continua como está e a produção vai para o mês fechado (dá para ver em "Mês da extração" e o Número mágico daquele mês usa ela). */
function extr_acum_base($mes)
{
    if (extr_mes_atual('acumulado') === $mes) { $r = db()->query('SELECT dados FROM parcial_acumulado ORDER BY id DESC LIMIT 1')->fetch(); return $r ? json_decode($r['dados'], true) : null; }
    $s = db()->prepare('SELECT dados FROM extr_meses WHERE tipo = ? AND mes = ?'); $s->execute(['acumulado', $mes]); $v = $s->fetchColumn();
    return $v ? json_decode($v, true) : null;
}
// grava o Acumulado CNC no mês certo: mês atual (ou mais novo) na tabela de sempre; mês anterior no mês fechado. Devolve 'atual' ou 'fechado'.
function extr_gravar_acumulado($d, $arquivo, $uid)
{
    if ($d['mes'] >= extr_mes_atual('acumulado')) { parcial_gravar('parcial_acumulado', $d, $arquivo, $uid); return 'atual'; }
    esteira_atualizar([], $d['linhas'] ?? []);
    $s = db()->prepare('SELECT id FROM extr_meses WHERE tipo = ? AND mes = ?'); $s->execute(['acumulado', $d['mes']]); $id = $s->fetchColumn();
    if ($id) db()->prepare('UPDATE extr_meses SET dados = ?, arquivo = ?, atualizado_em = ? WHERE id = ?')->execute([json_encode($d, JSON_UNESCAPED_UNICODE), $arquivo, agora(), (int)$id]);
    else db()->prepare('INSERT INTO extr_meses (tipo, mes, dados, arquivo, atualizado_em, fechado_em, fechado_por) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute(['acumulado', $d['mes'], json_encode($d, JSON_UNESCAPED_UNICODE), $arquivo, agora(), agora(), $uid]);
    return 'fechado';
}
// mês pedido para a extração: AAAA-MM, de até 3 meses atrás até o mês atual; devolve [primeiro dia, último dia (ou hoje)]
function extr_mes_pedido($mes)
{
    $hj = date('Y-m');
    if ($mes === '' || $mes === null) $mes = $hj;
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$mes) || $mes > $hj || $mes < date('Y-m', strtotime(date('Y-m-01') . ' -3 months'))) falha('Escolha o mês atual ou um dos 3 meses anteriores.');
    return [$mes, $mes . '-01', $mes === $hj ? date('Y-m-d') : date('Y-m-t', strtotime($mes . '-01'))];
}
function parcial_gravar($tabela, $d, $arquivo, $uid)
{
    // Acumulado CNC / Número mágico de outro mês: o mês que estava aqui vai para os meses fechados antes de ser substituído
    $tipoX = array_search($tabela, EXTR_TIPOS, true);
    if ($tipoX !== false && preg_match('/^\d{4}-\d{2}$/', (string)($d['mes'] ?? ''))) { $ant = db()->query("SELECT dados, criado_em FROM $tabela ORDER BY id DESC LIMIT 1")->fetch(); if ($ant && extr_mes_de($ant) !== $d['mes']) { extr_arquivar($tipoX, $uid); if ($tipoX === 'acumulado' && extr_mes_atual('nm') < $d['mes']) extr_arquivar('nm', $uid); } }   // o planejamento do mês que fechou vai junto (fica como o atual até chegar o do mês novo)
    // acompanhamento de propostas: toda extração de Digitadas do dia e de Propostas Pagas alimenta o acompanhamento
    if ($tabela === 'parcial_digitadas') { $ncA = nc_ades(); if ($ncA) $d['linhas'] = array_values(array_filter($d['linhas'] ?? [], function ($l) use ($ncA) { return !isset($ncA[(string)($l[3] ?? '')]); })); }   // Novo Consig: fica na tabela própria
    if ($tabela === 'parcial_digitadas') esteira_atualizar($d['linhas'] ?? []);
    elseif ($tabela === 'parcial_acumulado') esteira_atualizar([], $d['linhas'] ?? []);
    // guarda só a versão atual: a nova entra e todas as anteriores são apagadas (não acumula no banco)
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO $tabela (dados, arquivo, criado_em, criado_por) VALUES (?, ?, ?, ?)")
        ->execute([json_encode($d, JSON_UNESCAPED_UNICODE), $arquivo, agora(), $uid]);
    $novo = (int)$pdo->lastInsertId();
    $pdo->prepare("DELETE FROM $tabela WHERE id <> ?")->execute([$novo]);
    $pdo->commit();
}
function todos_perfis()
{
    return db()->query('SELECT id, nome, email, nivel, superior_id, loja_id, codigo, ativo, trocar_senha, criado_em FROM perfis ORDER BY nome')->fetchAll();
}
function buscar_perfil($id)
{
    $s = db()->prepare('SELECT id, nome, email, nivel, superior_id, loja_id, codigo, ativo, trocar_senha, criado_em FROM perfis WHERE id = ?');
    $s->execute([(int)$id]);
    $p = $s->fetch();
    return $p ?: null;
}
// ids da própria pessoa + todos abaixo dela (Master: todos)
function equipe_ids($me, $perfis)
{
    if (!(int)$me['ativo']) return [];
    if (in_array($me['nivel'], ['master', 'coordenador', 'qualidade'], true)) return array_map('intval', array_column($perfis, 'id'));   // coordenadora da qualidade: Relatório com a visão completa   // coordenador de consignado vê todas as regionais
    $ids = [(int)$me['id'] => true];
    $mudou = true;
    while ($mudou) {
        $mudou = false;
        foreach ($perfis as $p) {
            $sup = $p['superior_id'] === null ? null : (int)$p['superior_id'];
            if ($sup !== null && isset($ids[$sup]) && !isset($ids[(int)$p['id']])) { $ids[(int)$p['id']] = true; $mudou = true; }
        }
    }
    return array_keys($ids);
}

/* ---------------------------- acionamentos ---------------------------- */
// A fase é o número de contatos efetivos com aquele CPF no ciclo atual, contando a empresa toda.
// "Não atendeu" não avança a fase (fase 0 = cliente ainda sem fase, fica fora da agenda).
// Depois de um "Fechou" (ou de o cliente virar oportunidade perdida), o próximo contato com o mesmo CPF começa um ciclo novo, na fase 1.
// posicao = número do contato na história inteira do CPF; total_contatos = todos os contatos do CPF.
const SQL_FASE = 'SELECT a.*,
    (SELECT COALESCE(SUM(CASE WHEN b.peso_fase IS NOT NULL THEN b.peso_fase WHEN b.resultado <> \'nao_atendeu\' THEN 1 ELSE 0 END), 0) FROM acionamentos b WHERE b.cpf = a.cpf
        AND (b.data_contato < a.data_contato OR (b.data_contato = a.data_contato AND b.id <= a.id))
        AND NOT EXISTS (SELECT 1 FROM acionamentos c WHERE c.cpf = a.cpf AND (c.resultado = \'fechou\' OR c.perdido IS NOT NULL)
            AND (c.data_contato > b.data_contato OR (c.data_contato = b.data_contato AND c.id >= b.id))
            AND (c.data_contato < a.data_contato OR (c.data_contato = a.data_contato AND c.id < a.id)))) AS fase,
    (SELECT COUNT(*) FROM acionamentos b WHERE b.cpf = a.cpf
        AND (b.data_contato < a.data_contato OR (b.data_contato = a.data_contato AND b.id <= a.id))) AS posicao,
    (SELECT COUNT(*) FROM acionamentos c WHERE c.cpf = a.cpf) AS total_contatos
    FROM acionamentos a';

// aceita 1500, "1500.5", "1.500,50" ou "R$ 1.500,50"
function valor_monetario($v)
{
    if ($v === null || $v === '') return null;
    if (is_int($v) || is_float($v)) return round((float)$v, 2);
    $t = preg_replace('/[^\d,.\-]/', '', (string)$v);
    if (strpos($t, ',') !== false) $t = str_replace(',', '.', str_replace('.', '', $t));
    if (!is_numeric($t)) falha('Valor do contrato inválido.');
    $n = round((float)$t, 2);
    if ($n > 999999999) falha('Valor do contrato inválido.');
    return $n;
}
// Aba Seguros (Principal): até ser aprovada, só o Master vê. Para liberar para todos (com a hierarquia), troque para true
// aqui e em SEGUROS_LIBERADO no index.html.
const SEGUROS_LIBERADO = true;
function seguros_pode($me) { return SEGUROS_LIBERADO || $me['nivel'] === 'master'; }

/* ------------------------- Calculadora › Contratos (25/10/2026) -------------------------
   Contratos feitos via calculadora, lançados à mão (no lugar da planilha "Todas Lojas" do Google Sheets).
   Status: digitado → pago (ou cancelado). O mês do contrato: o do pagamento, se pago; senão, o da digitação.
   Enquanto CALC_LIBERADO = false, só o Master vê; liberado: coordenador de consignado, superintendente e Master (todos editam). */
const CALC_LIBERADO = true;   // 28/10/2026: liberada para o coordenador de consignado, que cuida dos meses
// Indicação: supervisores, feras e estagiários enviam clientes; o Fera Consignado (e o coordenador de consignado para cima) pega e atende.
// Enquanto INDICACAO_LIBERADO = false, só o Master vê (envia e atende, para testar). Os campos do formulário ainda vão ser definidos.
const INDICACAO_LIBERADO = true;   // liberada para todos em 29/10/2026 (cada um vê pela hierarquia)
const IND_STATUS = ['nova', 'atendimento', 'concluida', 'sem_sucesso', 'cancelada'];
const IND_ETAPAS = ['digitacao' => 'Pendente de digitação', 'banco' => 'Aguardando banco'];   // 04/11/2026: esteira do ticket em atendimento
// tipo do cliente indicado (29/10/2026): quem indica escolhe; quem pega o ticket vê
const IND_PRODUTOS = ['consignado' => 'Consignado', 'clt' => 'CLT/FGTS/Pessoal'];
// justificativa obrigatória do "Finalizar: sem sucesso" (30/10/2026)
const IND_MOTIVOS = ['Sem margem', 'Sem saldo / valor baixo', 'Cliente desistiu', 'Cliente não atende', 'Restrição / bloqueio do benefício', 'Documentação pendente ou inválida', 'Taxa ou condição não aceita', 'Fechou em outro lugar', 'Não é público do produto', 'Outro'];
// 28/10/2026: o coordenador de consignado cuida de toda a Calculadora (envia, atende e vê os documentos), mesmo antes de liberar para os demais cargos
function ind_envia($me) { return in_array($me['nivel'], ['master', 'coordenador'], true) || (INDICACAO_LIBERADO && in_array($me['nivel'], ['supervisor', 'consultor', 'estagiario'], true)); }
function ind_atende($me) { return nivel_n($me['nivel']) >= nivel_n('superintendente') || $me['nivel'] === 'coordenador' || (INDICACAO_LIBERADO && ($me['nivel'] === 'fera_consig' || $me['nivel'] === 'coordenador' || nivel_n($me['nivel']) >= nivel_n('superintendente'))); }
// documentos das indicações: até 2 MB cada, até 10 por indicação; PDF, JPG, PNG e WEBP (conferidos pelo conteúdo do arquivo).
// Ficam para sempre na pasta "documentos" (bloqueada para acesso direto); só abre quem enviou a indicação e quem atende.
const IND_ARQ_MAX = 2 * 1024 * 1024;
const IND_ARQ_POR_INDICACAO = 10;
const IND_TIPOS_DOC = ['RG / CNH', 'CPF', 'Comprovante de residência', 'Contracheque', 'Extrato do INSS', 'Extrato bancário', 'Contrato', 'Print dos contratos disponíveis', 'Outro'];
// print da tela com os contratos disponíveis (o Fera Consignado cola na devolutiva): vale só para aquele atendimento, não é reaproveitado
const IND_TIPOS_NAO_REAP = ['Print dos contratos disponíveis'];
// documentos que mudam a cada contrato: não dá para reaproveitar, tem que mandar de novo (o antigo continua guardado)
const IND_TIPOS_RENOVA = ['Contracheque', 'Extrato do INSS', 'Extrato bancário'];
// documentos já guardados de um CPF (de indicações anteriores) que podem ser reaproveitados: um por tipo, o mais recente
function ind_docs_reaproveitaveis($cpf)
{
    $s = db()->prepare("SELECT a.* FROM calc_ind_arquivos a JOIN calc_indicacoes i ON i.id = a.indicacao_id WHERE i.cpf = ? AND a.removido_em IS NULL ORDER BY a.id DESC");
    $s->execute([$cpf]); $out = []; $vistos = [];
    foreach ($s->fetchAll() as $a) {
        $tipo = $a['tipo_doc'] ?: 'Outro';
        if (in_array($tipo, IND_TIPOS_RENOVA, true) || in_array($tipo, IND_TIPOS_NAO_REAP, true)) continue;
        $k = $tipo === 'Outro' ? 'Outro#' . $a['sha256'] : $tipo;   // "Outro": cada arquivo diferente conta
        if (isset($vistos[$k])) continue; $vistos[$k] = 1;
        $out[] = $a;
    }
    return $out;
}
/* ---------- Campanhas (26/10/2026) ----------
   A Coordenadora da Qualidade (e o superintendente e o Master) cria, edita e exclui; todos leem e marcam "Li e entendi".
   Imagem e PDF ficam na pasta documentos/campanhas (fechada para o navegador), servidos pelo próprio servidor. */
const CAMP_ARQ_MAX = 2 * 1024 * 1024;
const CAMP_ALVO_NIVEIS = ['consultor', 'estagiario', 'supervisor', 'regional'];   // quem conta no "Li e entendi"
// hierarquias escolhidas na campanha (30/10/2026); lista vazia = todas
function camp_niveis($c) { $n = array_values(array_intersect(CAMP_ALVO_NIVEIS, explode(',', (string)($c['niveis'] ?? '')))); return $n; }
function camp_nivel_ok($c, $nivel) { $n = camp_niveis($c); return !$n || !in_array($nivel, CAMP_ALVO_NIVEIS, true) || in_array($nivel, $n, true); }
function camp_gestor($me) { return $me['nivel'] === 'qualidade' || nivel_n($me['nivel']) >= nivel_n('superintendente'); }
function camp_situacao($c) { $h = date('Y-m-d'); return $c['inicio'] > $h ? 'agendada' : ($c['fim'] < $h ? 'encerrada' : 'ativa'); }
// regional (código, ex.: RJ1) de cada pessoa, calculada uma vez por chamada
function camp_regionais($perfis)
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    foreach ($perfis as $p) $cache[(int)$p['id']] = minha_regional_codigo($p, $perfis);
    return $cache;
}
function camp_ve($me, $c, $perfis)
{
    if ($c['removido_em'] !== null) return false;
    if (camp_gestor($me)) return true;
    if (camp_situacao($c) === 'agendada') return false;
    if (!camp_nivel_ok($c, $me['nivel'])) return false;
    if ($c['publico'] !== 'regional' || ve_todas_regionais($me)) return true;
    $r = camp_regionais($perfis)[(int)$me['id']] ?? null;
    return $r !== null && $r === strtoupper(trim((string)$c['regional']));
}
// pessoas que precisam ler a campanha (ativas, das lojas; na campanha de uma regional, só as dessa regional)
function camp_alvo($c, $perfis)
{
    $regs = camp_regionais($perfis); $out = [];
    foreach ($perfis as $p) {
        if (empty($p['ativo']) || !in_array($p['nivel'], CAMP_ALVO_NIVEIS, true) || !camp_nivel_ok($c, $p['nivel'])) continue;
        if ($c['publico'] === 'regional' && ($regs[(int)$p['id']] ?? null) !== strtoupper(trim((string)$c['regional']))) continue;
        $out[] = $p;
    }
    return $out;
}
function camp_publica($c)
{
    return ['id' => (int)$c['id'], 'titulo' => $c['titulo'], 'resumo' => $c['resumo'], 'texto' => (string)$c['texto'], 'inicio' => $c['inicio'], 'fim' => $c['fim'],
        'publico' => $c['publico'], 'regional' => $c['regional'], 'niveis' => camp_niveis($c), 'fixada' => (int)$c['fixada'] === 1, 'situacao' => camp_situacao($c),
        'img' => $c['img_arquivo'] ? substr(sha1($c['img_arquivo']), 0, 10) : null, 'img_w' => $c['img_w'] === null ? null : (int)$c['img_w'], 'img_h' => $c['img_h'] === null ? null : (int)$c['img_h'],
        'pdf' => $c['pdf_arquivo'] ? ['nome' => $c['pdf_nome'], 'tamanho' => (int)$c['pdf_tam']] : null, 'versao' => (int)$c['versao'],
        'criado_em' => str_replace(' ', 'T', (string)$c['criado_em']), 'atualizado_em' => str_replace(' ', 'T', (string)$c['atualizado_em'])];
}
function camp_guardar_arquivo($f, $tipos)
{
    if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
        falha(in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Arquivo maior que 2 MB.' : 'O arquivo não chegou ao servidor. Tente de novo.');
    }
    if ((int)$f['size'] > CAMP_ARQ_MAX) falha('Arquivo maior que 2 MB.');
    if ((int)$f['size'] <= 0) falha('Arquivo vazio.');
    $mime = ind_mime($f['tmp_name']);
    if (!$mime || !in_array($mime, $tipos, true)) falha($tipos === ['application/pdf'] ? 'O anexo precisa ser um PDF.' : 'A imagem precisa ser JPG, PNG ou WEBP.');
    $sub = 'campanhas/' . date('Y/m'); $pasta = ind_pasta() . '/' . $sub;
    if (!is_dir($pasta) && !@mkdir($pasta, 0750, true)) falha('Não foi possível guardar o arquivo no servidor.', 500);
    $nome = bin2hex(random_bytes(20)) . '.bin';
    if (!@move_uploaded_file($f['tmp_name'], $pasta . '/' . $nome)) falha('Não foi possível guardar o arquivo no servidor.', 500);
    $dim = $mime === 'application/pdf' ? null : @getimagesize($pasta . '/' . $nome);
    return ['arquivo' => $sub . '/' . $nome, 'mime' => $mime, 'w' => $dim ? (int)$dim[0] : null, 'h' => $dim ? (int)$dim[1] : null, 'tam' => (int)$f['size'],
        'nome' => texto(preg_replace('/[\x00-\x1F\\\\\/:*?"<>|]+/u', '_', (string)($f['name'] ?? 'anexo.pdf')), 200) ?: 'anexo.pdf'];
}
function camp_buscar($id)
{
    $s = db()->prepare('SELECT * FROM campanhas WHERE id = ?'); $s->execute([(int)$id]); return $s->fetch();
}
function ind_pasta()
{
    $d = __DIR__ . '/documentos';
    if (!is_dir($d)) { if (!@mkdir($d, 0750, true)) falha('Não foi possível criar a pasta dos documentos no servidor.', 500); }
    if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "# documentos de clientes: nunca abrir direto pelo navegador\nOptions -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    if (!is_file($d . '/index.html')) @file_put_contents($d . '/index.html', '');
    return $d;
}
// tipo real pelo começo do arquivo (não confia na extensão)
function ind_mime($caminho)
{
    $h = (string)@file_get_contents($caminho, false, null, 0, 16);
    if (strncmp($h, '%PDF', 4) === 0) return 'application/pdf';
    if (strncmp($h, "\xFF\xD8\xFF", 3) === 0) return 'image/jpeg';
    if (strncmp($h, "\x89PNG\r\n\x1A\n", 8) === 0) return 'image/png';
    if (strncmp($h, 'RIFF', 4) === 0 && substr($h, 8, 4) === 'WEBP') return 'image/webp';
    return null;
}
// pode ver os documentos: quem enviou a indicação e quem atende
// Fera Consignado: só os documentos das indicações que ele pegou; coordenador de consignado para cima e Master: todas
function ind_pode_ver($me, $x)
{
    if ((int)$x['de_id'] === (int)$me['id']) return true;
    if (!ind_atende($me)) return false;
    if ($me['nivel'] === 'fera_consig') return isset($x['responsavel_id']) && (int)$x['responsavel_id'] === (int)$me['id'];
    return true;
}
// Relatório de indicações (gestão): coordenador de consignado, coordenadora da qualidade, superintendente e Master; regional e supervisor quando a Indicação for liberada para as lojas
// supervisor e regional: acompanham (só leitura) as indicações das lojas deles; os documentos continuam só com quem enviou e quem atende
function ind_gestor_loja($me) { return INDICACAO_LIBERADO && in_array($me['nivel'], ['supervisor', 'regional'], true); }
function ind_le($me, $x) {
    if (ind_pode_ver($me, $x)) return true;
    if (!ind_gestor_loja($me) || $x['loja_id'] === null) return false;
    static $lj = null; if ($lj === null) $lj = fdna_lojas($me, todos_perfis());
    return $lj === null || in_array((int)$x['loja_id'], $lj, true);
}
// aba Financeiro: superintendente, Master e o próprio Financeiro. FIN_ACOES: o que o cargo Financeiro pode chamar no servidor.
function fin_pode($me) { return nivel_n($me['nivel']) >= nivel_n('superintendente') || $me['nivel'] === 'financeiro'; }
const FIN_ACOES = ['versao', 'notifLidas', 'perfis', 'lojas', 'aoVivo', 'finFechamento', 'finSalvarFechamento', 'finExcluirFechamento'];
function ind_rel_pode($me) { return nivel_n($me['nivel']) >= nivel_n('superintendente') || in_array($me['nivel'], ['coordenador', 'qualidade'], true) || (INDICACAO_LIBERADO && in_array($me['nivel'], ['regional', 'supervisor'], true)); }
function ind_chefe($me) { return $me['nivel'] === 'coordenador' || nivel_n($me['nivel']) >= nivel_n('superintendente'); }
// Calculadora › Documentos de clientes: busca por CPF ou nome, para controle de fraude (coordenador de consignado, coordenadora da qualidade e acima)
function ind_docs_pode($me) { return nivel_n($me['nivel']) >= nivel_n('superintendente') || in_array($me['nivel'], ['coordenador', 'qualidade'], true); }   // anti-fraude: coordenador de consignado, coordenadora da qualidade e acima (29/10/2026)
function ind_publica($x)
{
    foreach (['id'] as $k) $x[$k] = (int)$x[$k];
    foreach (['de_id', 'loja_id', 'responsavel_id'] as $k) $x[$k] = $x[$k] === null ? null : (string)$x[$k];
    $x['aguardando'] = (int)($x['aguardando'] ?? 0);
    $x['dados'] = $x['dados'] ? json_decode($x['dados'], true) : null;
    $x['de_nome'] = nome_pessoa($x['de_id']); $x['responsavel_nome'] = $x['responsavel_id'] ? nome_pessoa($x['responsavel_id']) : null;
    return $x;
}
// Indicação como ticket (28/10/2026): histórico de tudo o que aconteceu, com a devolutiva de quem atende e as respostas de quem enviou
function ind_evento($id, $uid, $tipo, $texto = null, $de = null, $para = null)
{
    db()->prepare('INSERT INTO calc_ind_eventos (indicacao_id, autor_id, tipo, status_de, status_para, texto, em) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([(int)$id, (int)$uid, $tipo, $de, $para, $texto, agora()]);
    db()->prepare('UPDATE calc_indicacoes SET atualizado_em = ? WHERE id = ?')->execute([agora(), (int)$id]);   // a outra parte vê na hora (ao vivo)
    ind_marcar_lida($id, $uid);
}
function ind_marcar_lida($id, $uid)
{
    db()->prepare('DELETE FROM calc_ind_lidas WHERE indicacao_id = ? AND usuario_id = ?')->execute([(int)$id, (int)$uid]);
    db()->prepare('INSERT INTO calc_ind_lidas (indicacao_id, usuario_id, visto_em) VALUES (?, ?, ?)')->execute([(int)$id, (int)$uid, agora()]);
}
function ind_texto_devolutiva($t)
{
    $t = texto($t, 2000);
    if ($t && preg_match('/\bsenha\b/iu', $t)) falha('Não escreva senhas de clientes na devolutiva.');
    return $t;
}
// o histórico do ticket (do envio até a finalização), também usado na aba Documentos de clientes (anti-fraude)
function ind_eventos_de($x)
{
    $s = db()->prepare('SELECT * FROM calc_ind_eventos WHERE indicacao_id = ? ORDER BY id'); $s->execute([(int)$x['id']]);
    $ev = array_map(function ($e) use ($x) { $a = (int)$e['autor_id'];
        return ['tipo' => $e['tipo'], 'de' => $e['status_de'], 'para' => $e['status_para'], 'texto' => $e['texto'], 'em' => str_replace(' ', 'T', (string)$e['em']), 'autor' => nome_pessoa($a), 'autor_id' => (string)$a,
            'papel' => $a === (int)$x['de_id'] ? 'enviou' : ($x['responsavel_id'] !== null && $a === (int)$x['responsavel_id'] ? 'atende' : 'coordenacao')]; }, $s->fetchAll());
    // indicações de antes do histórico: o envio vem dos dados da própria indicação
    if (!$ev || $ev[0]['tipo'] !== 'enviou') array_unshift($ev, ['tipo' => 'enviou', 'de' => null, 'para' => null, 'texto' => $x['observacao'], 'em' => str_replace(' ', 'T', (string)$x['criado_em']), 'autor' => nome_pessoa($x['de_id']), 'autor_id' => (string)$x['de_id'], 'papel' => 'enviou', 'antigo' => true]);
    return $ev;
}
// contratos da Calculadora lançados a partir do ticket
function ind_contratos_de($id)
{
    $q = db()->prepare('SELECT * FROM calc_contratos WHERE indicacao_id = ? ORDER BY id'); $q->execute([(int)$id]);
    return array_map('calc_resumo', $q->fetchAll());
}
function calc_resumo($c)
{
    return ['id' => (int)$c['id'], 'ade' => $c['ade'], 'produto' => $c['produto'], 'banco' => $c['banco'], 'convenio' => $c['convenio'] ?? null, 'prazo' => isset($c['prazo']) && $c['prazo'] !== null ? (int)$c['prazo'] : null, 'status' => $c['status'],
        'valor_contrato' => isset($c['valor_contrato']) && $c['valor_contrato'] !== null ? (float)$c['valor_contrato'] : null, 'valor_calc' => $c['valor_calc'] === null ? null : (float)$c['valor_calc'],
        'data_digitacao' => $c['data_digitacao'], 'data_pagamento' => $c['data_pagamento'], 'loja' => $c['loja_nome'] ?? null, 'vendedor' => $c['vendedor'] ?? null, 'digitado_por' => $c['digitado_por'] ?? null,
        'indicacao_id' => isset($c['indicacao_id']) && $c['indicacao_id'] !== null ? (int)$c['indicacao_id'] : null, 'aprovado_por' => !empty($c['aprovado_por']) ? nome_pessoa($c['aprovado_por']) : null, 'aprovado_em' => $c['aprovado_em'] ?? null];
}
// versão da lista (para a atualização a cada 2 segundos): muda quando alguma indicação é criada ou alterada
function ind_versao() { $r = db()->query('SELECT COUNT(*) n, MAX(atualizado_em) m, MAX(id) i FROM calc_indicacoes')->fetch(); return $r['n'] . '|' . $r['m'] . '|' . $r['i']; }
// status da planilha de vendas (28/10/2026). "pago_aprovar": marcado como Pago por quem atende, esperando o coordenador de consignado aprovar;
// só o Pago aprovado soma na Calculadora. O mês do contrato: o do pagamento (pago e pago_aprovar) ou o da digitação (os demais).
const CALC_STATUS = ['digitado', 'analise', 'pendente', 'saldo_retornado', 'pago_aprovar', 'pago', 'cancelado', 'reprovado'];
const CALC_PAGOS_SQL = "('pago', 'pago_aprovar')";
function calc_e_pago($s) { return $s === 'pago' || $s === 'pago_aprovar'; }
// quem aprova o Pago e cuida de tudo: coordenador de consignado, superintendente e Master. O Fera Consignado (quem atende os tickets)
// vê e mexe só nos contratos dele (que lançou ou dos tickets que atende); o Pago dele vai para aprovação.
function calc_aprova($me) { return calc_pode($me); }
function calc_ve($me) { return calc_pode($me) || $me['nivel'] === 'fera_consig'; }
function calc_meu($me, $c)
{
    if (calc_pode($me)) return true;
    if ((int)($c['criado_por'] ?? 0) === (int)$me['id']) return true;
    if (!empty($c['indicacao_id'])) { $s = db()->prepare('SELECT responsavel_id FROM calc_indicacoes WHERE id = ?'); $s->execute([(int)$c['indicacao_id']]); return (int)$s->fetchColumn() === (int)$me['id']; }
    return false;
}
function calc_pode($me) { return nivel_n($me['nivel']) >= nivel_n('superintendente') || (CALC_LIBERADO && ($me['nivel'] === 'coordenador' || nivel_n($me['nivel']) >= nivel_n('superintendente'))); }
function calc_num($v)
{
    if ($v === null || $v === '') return null;
    if (is_numeric($v)) return round((float)$v, 2);
    $t = str_replace(['R$', ' '], '', (string)$v);
    if (preg_match('/^-?\d{1,3}(\.\d{3})*(,\d+)?$|^-?\d+(,\d+)?$/', $t)) $t = str_replace(',', '.', str_replace('.', '', $t));
    return is_numeric($t) ? round((float)$t, 2) : null;
}
// valida e normaliza um contrato; $parcial = true só confere os campos que vieram (edição de um campo)
function calc_limpar($d)
{
    $t = function ($k, $n) use ($d) { return texto($d[$k] ?? null, $n); };
    $cpf = preg_replace('/\D/', '', (string)($d['cpf'] ?? ''));
    if ($cpf !== '' && strlen($cpf) < 11) $cpf = str_pad($cpf, 11, '0', STR_PAD_LEFT);
    if ($cpf !== '' && strlen($cpf) !== 11) falha('CPF inválido: confira os 11 dígitos.');
    $dig = (string)($d['data_digitacao'] ?? '');
    if (!data_valida($dig)) falha('Informe a data da digitação.');
    $status = (string)($d['status'] ?? 'digitado');
    if (!in_array($status, CALC_STATUS, true)) falha('Status inválido.');
    $pag = (string)($d['data_pagamento'] ?? '');
    if (calc_e_pago($status)) { if (!data_valida($pag)) falha('Informe a data do pagamento.'); if ($pag < $dig) falha('O pagamento não pode ser antes da digitação.'); }
    else $pag = null;
    $nome = $t('nome', 150);
    if (!$nome && $cpf === '') falha('Informe o nome ou o CPF do cliente.');
    $obs = $t('observacao', 2000);
    if ($obs && preg_match('/\bsenha\b/iu', $obs)) falha('Não guarde senhas de clientes na observação.');
    $prazo = $d['prazo'] ?? null; $prazo = ($prazo === null || $prazo === '') ? null : (int)$prazo;
    if ($prazo !== null && ($prazo < 1 || $prazo > 240)) falha('Prazo inválido (em meses).');
    $lj = $d['loja_id'] ?? null; $lj = ($lj === null || $lj === '') ? null : (int)$lj;
    return ['loja_id' => $lj, 'loja_nome' => $t('loja_nome', 120), 'regional' => $t('regional', 60), 'origem' => $t('origem', 40), 'vendedor' => $t('vendedor', 120),
        'nome' => $nome, 'cpf' => $cpf ?: null, 'telefone' => $t('telefone', 30), 'ade' => $t('ade', 40), 'produto' => $t('produto', 60), 'banco' => $t('banco', 60),
        'valor_contrato' => calc_num($d['valor_contrato'] ?? null), 'valor_calc' => calc_num($d['valor_calc'] ?? null), 'liquido' => calc_num($d['liquido'] ?? null),
        'convenio' => $t('convenio', 60), 'prazo' => $prazo, 'status' => $status, 'digitado_por' => $t('digitado_por', 60), 'data_digitacao' => $dig, 'data_pagamento' => $pag, 'observacao' => $obs];
}
function calc_hist($id, $acao, $antes, $depois, $uid)
{
    db()->prepare('INSERT INTO calc_historico (contrato_id, acao, antes, depois, usuario_id, em) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([(int)$id, $acao, $antes ? json_encode($antes, JSON_UNESCAPED_UNICODE) : null, $depois ? json_encode($depois, JSON_UNESCAPED_UNICODE) : null, $uid, agora()]);
}
function calc_publico($c)
{
    foreach (['id', 'loja_id', 'prazo', 'criado_por', 'atualizado_por'] as $k) $c[$k] = $c[$k] === null ? null : (int)$c[$k];
    foreach (['valor_contrato', 'valor_calc', 'liquido'] as $k) $c[$k] = $c[$k] === null ? null : (float)$c[$k];
    foreach (['loja_id', 'criado_por', 'atualizado_por'] as $k) $c[$k] = $c[$k] === null ? null : (string)$c[$k];
    return $c;
}
// inserir um contrato (sem conferir permissão); devolve o id ou falha (ADE repetido)
function calc_inserir($v, $uid)
{
    $pdo = db();
    if ($v['ade']) { $s = $pdo->prepare('SELECT id FROM calc_contratos WHERE ade = ?'); $s->execute([$v['ade']]); if ($s->fetchColumn()) falha('O ADE ' . $v['ade'] . ' já foi lançado.'); }
    if ($v['ade']) { $s = $pdo->prepare('SELECT ades_anteriores FROM calc_contratos WHERE ades_anteriores LIKE ?'); $s->execute(['%' . $v['ade'] . '%']);   // ADE antiga de um contrato que teve a ADE trocada
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $l) if (in_array($v['ade'], explode(',', (string)$l), true)) falha('O ADE ' . $v['ade'] . ' já foi lançado (é a ADE anterior de um contrato).'); }
    $ks = array_keys($v);
    $pdo->prepare('INSERT INTO calc_contratos (' . implode(', ', $ks) . ', criado_por, criado_em) VALUES (' . implode(', ', array_fill(0, count($ks), '?')) . ', ?, ?)')->execute(array_merge(array_values($v), [$uid, agora()]));
    $id = (int)$pdo->lastInsertId();
    calc_hist($id, 'criou', null, $v, $uid);
    return $id;
}
/* ------------------------- Calculadora › Meses (28/10/2026) -------------------------
   O coordenador de consignado (e o superintendente e o Master) cuida dos meses sem mexer no sistema:
   - Iniciar o próximo mês: cria o mês com a configuração copiada do anterior (listas do formulário, regional das lojas fora do sistema e meta).
   - Configurar: muda as listas, as regionais e a meta do mês (só com o mês aberto).
   - Fechar: trava os contratos do mês (não dá para lançar, editar, excluir nem pagar dentro dele). O digitado de um mês fechado ainda pode ser pago num mês aberto.
   - Reabrir: com motivo obrigatório. Tudo fica registrado (quem, quando e por quê).
   Mês sem registro conta como aberto e usa a configuração do último mês configurado antes dele. */
const CALC_LISTAS_CHAVES = ['origem', 'produto', 'banco', 'convenio', 'digitado_por', 'prazo'];
const CALC_CFG_PADRAO = [
    'listas' => [
        'origem' => ['ATIVO', 'INDICAÇÃO', 'CLIENTE LOJA'],
        'produto' => ['REFIN PORT', 'CONSIG NOVO', 'REFIN CONSIG', 'PORT', 'FGTS', 'CONSIG CLT NOVO', 'BOLSA FAMÍLIA', 'CRÉDITO PESSOAL'],
        'banco' => ['QUALIBANKING', 'FACTA', 'C6', 'BRB', 'CAIXA', 'DAYCOVAL', 'CREFISA', 'BANRISUL', 'PRESENÇA', 'DIGA', 'PICPAY', 'SANTANDER'],
        'convenio' => ['INSS', 'PRIVADO', 'FEDERAL', 'FORÇAS ARMADAS', 'BOLSA FAMÍLIA'],
        'digitado_por' => ['PRISCILA', 'DUDA', 'BIANCA', 'GERUISA', 'GAB', 'RECREIO'],
        'prazo' => ['108', '96', '84', '72', '60', '48', '36', '24', '12'],
    ],
    'regionais' => ['RIO DAS OSTRAS' => 'RJ1', 'CAMPOS I' => 'RJ1', 'CAMPOS II' => 'RJ1', 'ITAPERUNA' => 'RJ1', 'MACAE' => 'RJ1', 'SAO FIDELIS' => 'RJ1', 'PARAIBA DO SUL' => 'RJ1', 'TRES RIOS' => 'RJ1', 'JOY SAO FRANCISCO' => 'RJ1',
        'FREGUESIA' => 'RJ2', 'SAO PEDRO DA ALDEIA' => 'RJ2', 'VALENCA' => 'RJ2', 'NITEROI' => 'RJ2', 'SAO GONCALO' => 'RJ2', 'BARRA DO PIRAI' => 'RJ2', 'VASSOURAS' => 'RJ2', 'CAMPO GRANDE' => 'RJ2', 'PARACAMBI' => 'RJ2',
        'ALEM PARAIBA MG' => 'RJ2', 'ROCHA MIRANDA' => 'RJ2', 'RIACHUELO' => 'RJ2', 'JOY CAMPO GRANDE' => 'RJ2', 'SANTA CECILIA SP' => 'SP', 'SAUDE SP' => 'SP', 'VILA MASCOTE SP' => 'SP', 'BRAS SP' => 'SP'],
    'meta' => null,
];
function calc_cfg_limpar($c)
{
    $c = is_array($c) ? $c : []; $out = ['listas' => [], 'regionais' => [], 'meta' => null];
    foreach (CALC_LISTAS_CHAVES as $k) {
        $vs = []; foreach ((is_array($c['listas'][$k] ?? null) ? $c['listas'][$k] : []) as $v) { $v = trim(preg_replace('/\s+/u', ' ', (string)$v)); if ($v === '' || mb_strlen($v) > 60) continue; if ($k === 'prazo' && !preg_match('/^\d{1,3}$/', $v)) falha('Prazo inválido na lista: "' . $v . '" (só números de meses).'); $v = mb_strtoupper($v); $vs[$v] = $v; }
        if (count($vs) > 150) falha('Lista grande demais (máximo de 150 itens).');
        $out['listas'][$k] = array_values($vs);
    }
    foreach ((is_array($c['regionais'] ?? null) ? $c['regionais'] : []) as $loja => $reg) {
        $loja = trim((string)$loja); $reg = trim((string)$reg); if ($loja === '' || $reg === '') continue;
        if (mb_strlen($loja) > 80 || mb_strlen($reg) > 20) falha('Loja ou regional com nome grande demais: ' . mb_substr($loja, 0, 40) . '.');
        $out['regionais'][mb_strtoupper($loja)] = mb_strtoupper($reg);
    }
    if (count($out['regionais']) > 300) falha('Lojas demais na lista de regionais (máximo de 300).');
    $m = $c['meta'] ?? null;
    if ($m !== null && $m !== '') { $m = calc_num($m); if ($m === null || $m < 0 || $m > 1e10) falha('Meta inválida.'); $out['meta'] = $m; }
    return $out;
}
function calc_periodos()
{
    $out = [];
    foreach (db()->query('SELECT * FROM calc_periodos ORDER BY mes')->fetchAll() as $r) { $r['config'] = $r['config'] ? (json_decode($r['config'], true) ?: null) : null; $out[$r['mes']] = $r; }
    return $out;
}
// configuração que vale para o mês: a dele; senão as listas e regionais do último mês configurado antes (ou do primeiro depois, ou as padrão), sem meta
function calc_cfg_de($mes, $per)
{
    if (!empty($per[$mes]['config'])) return $per[$mes]['config'];
    $antes = null; $depois = null;
    foreach ($per as $m => $r) { if (empty($r['config'])) continue; if ($m < $mes) $antes = $r['config']; elseif ($depois === null) $depois = $r['config']; }
    $c = $antes ?? $depois ?? CALC_CFG_PADRAO; $c['meta'] = null;   // a meta é de cada mês: não passa de um mês para outro
    return $c;
}
function calc_mes_seguinte($mes) { return date('Y-m', strtotime($mes . '-01 +1 month')); }
function calc_mes_nome($mes) { $n = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro']; return $n[(int)substr($mes, 5, 2) - 1] . '/' . substr($mes, 0, 4); }
function calc_mes_c($c) { $d = calc_e_pago($c['status'] ?? '') ? ($c['data_pagamento'] ?? '') : ($c['data_digitacao'] ?? ''); return substr((string)$d, 0, 7); }
function calc_fechados() { return array_flip(db()->query("SELECT mes FROM calc_periodos WHERE status = 'fechado'")->fetchAll(PDO::FETCH_COLUMN)); }
function calc_trava($mes, $fech, $oque = 'alterar contratos')
{
    if ($mes !== '' && isset($fech[$mes])) falha('O mês de ' . calc_mes_nome($mes) . ' está fechado: não dá para ' . $oque . ' nele. Para corrigir, reabra o mês em Contratos › Meses (fica registrado).', 409);
}
// Parcial › Calculadora: os contratos de um mês como vão para a parcial (a foto que o coordenador envia)
function calc_foto($mes)
{
    $ini = $mes . '-01'; $fim = date('Y-m-t', strtotime($ini));
    $s = db()->prepare("SELECT id, loja_id, loja_nome, regional, vendedor, nome, cpf, ade, produto, banco, convenio, prazo, origem, status, valor_contrato, valor_calc, data_digitacao, data_pagamento FROM calc_contratos WHERE (status IN " . CALC_PAGOS_SQL . " AND data_pagamento BETWEEN ? AND ?) OR (status NOT IN " . CALC_PAGOS_SQL . " AND data_digitacao BETWEEN ? AND ?) ORDER BY COALESCE(data_pagamento, data_digitacao) DESC, id DESC");
    $s->execute([$ini, $fim, $ini, $fim]);
    $rows = array_map(function ($c) { foreach (['id', 'loja_id', 'prazo'] as $k) $c[$k] = $c[$k] === null ? null : (int)$c[$k]; foreach (['valor_contrato', 'valor_calc'] as $k) $c[$k] = $c[$k] === null ? null : round((float)$c[$k], 2); return $c; }, $s->fetchAll(PDO::FETCH_ASSOC));
    return [$rows, md5(json_encode($rows))];
}
function calc_pub_info($r) { return $r ? ['id' => (int)$r['id'], 'mes' => $r['mes'], 'n' => (int)$r['n'], 'em' => str_replace(' ', 'T', (string)$r['criado_em']), 'por' => $r['criado_por'] ? nome_pessoa($r['criado_por']) : null, 'hash' => $r['hash']] : null; }
function calc_log_mes($mes, $acao, $motivo, $uid)
{
    db()->prepare('INSERT INTO calc_periodos_log (mes, acao, motivo, usuario_id, em) VALUES (?, ?, ?, ?, ?)')->execute([$mes, $acao, $motivo, $uid, agora()]);
}
function seguro_publico($r)
{
    return ['id' => (int)$r['id'], 'cpf' => $r['cpf'], 'nome_cliente' => $r['nome_cliente'], 'ade' => $r['ade'], 'consultor_id' => (string)$r['consultor_id'],
        'data_insercao' => $r['data_insercao'], 'criado_por' => (string)$r['criado_por'], 'criado_em' => str_replace(' ', 'T', (string)$r['criado_em']),
        'status' => $r['status'] ?? 'pendente', 'validado_por' => isset($r['validado_por']) && $r['validado_por'] !== null ? (string)$r['validado_por'] : null,
        'validado_em' => isset($r['validado_em']) && $r['validado_em'] ? str_replace(' ', 'T', (string)$r['validado_em']) : null, 'motivo' => $r['motivo'] ?? null,
        'produto' => $r['produto'] ?? null];
}
// Painel FAM + MED: time da planilha (coluna TIME) de cada franquia, para somar os seguros aprovados no app depois da planilha
const SGP_TIMES = ['55724' => 'Freguesia', '55736' => 'Campos I', '55737' => 'Campos II', '55738' => 'Itaperuna', '55739' => 'Macaé', '55740' => 'São P Aldeia',
    '55741' => 'Valença', '56002' => 'São Fidelis', '56034' => 'Niterói', '56130' => 'Rio das Ostras', '56551' => 'Paraíba do Sul', '56552' => 'Três Rios',
    '56553' => 'Vassouras', '56676' => 'Paracambi', '56677' => 'Campo Grande', '56678' => 'Além Paraíba', '56742' => 'Rocha Miranda', '56842' => 'Riachuelo',
    '57097' => 'Santa Cicília', '57098' => 'Saúde', '57309' => 'Vila Mascote', '57269' => 'Brás'];
// soma ao painel da planilha os seguros validados e pendentes (não os recusados) com data a partir do dia do envio da planilha (a planilha traz até o dia anterior; assim não conta duas vezes)
// Seguros (30/10/2026): consultores que vendem sempre pela loja Joy, qualquer que seja a franquia em que o seguro aparece no BI
// (o BI escreve o nome com erro às vezes, por isso as duas grafias)
const SG_FERAS_JOY = [
    'barra do pirai' => ['LUIZ FELIPE DE SOUZA OLIVERA', 'LUIZ FELIPE DE SOUZA OLIVEIRA', 'LUIZ OLIVEIRA'],
];
function sg_joy_fixo($cons, $ctx)
{
    foreach ($ctx['sats'] as $sat) { if (!$sat['loja_id'] || empty(SG_FERAS_JOY[$sat['chave']])) continue;
        foreach (SG_FERAS_JOY[$sat['chave']] as $n) if (rq_norm($n) === rq_norm($cons)) return (int)$sat['loja_id']; }   // nome exato (sem acento e maiúsculas): não pega outro Luiz
    // digitadores das lojas Joy no Novo Consig (pelo CPF → nome): a venda é da loja Joy
    foreach (NC_DIGITADORES_JOY as $cpf => $n) if (rq_norm($n) === rq_norm($cons) && isset(NC_JOY_LOJA[$cpf])) foreach ($ctx['sats'] as $sat) if ($sat['chave'] === NC_JOY_LOJA[$cpf] && $sat['loja_id']) return (int)$sat['loja_id'];
    return null;
}
function sgp_somar_aprovados($d, $corte, $perfis, $fimMes = '9999-12-31')
{
    // entram os validados e os pendentes (ainda não validados); os recusados saem do painel. Só os do mês do painel.
    $q = db()->prepare("SELECT consultor_id, produto, SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) p, COUNT(*) n FROM seguros WHERE status IN ('validado', 'pendente') AND data_insercao >= ? AND data_insercao <= ? GROUP BY consultor_id, produto");
    $q->execute([$corte, $fimMes]);
    $lojas = []; foreach (db()->query('SELECT id, nome, codigo FROM lojas')->fetchAll() as $l) $lojas[(int)$l['id']] = $l;
    $idx = []; foreach ($d['lojas'] as $i => $l) $idx[rq_norm($l[1])] = $i;
    $add = 0; $fora = 0; $semProd = 0; $pend = 0;
    foreach ($q->fetchAll() as $x) {
        $n = (int)$x['n'];
        if (!in_array($x['produto'], ['med', 'fam'], true)) { $semProd += $n; continue; }
        $lj = loja_de((int)$x['consultor_id'], $perfis); $l = $lj ? ($lojas[$lj] ?? null) : null; $i = null;
        if ($l) {
            $nome = rq_norm($l['nome']);
            if (preg_match('/\bjoy\b/', $nome)) {
                // loja Joy: o time "Joy X" da planilha; se não houver, o time "X" (ex.: "São Francisco" = Joy São Francisco)
                $sem = function ($t) { return trim(preg_replace('/\s+/', ' ', preg_replace('/\bjoy\b/', '', $t))); };
                foreach ($idx as $k => $j) if (preg_match('/\bjoy\b/', $k) && $sem($k) === $sem($nome)) { $i = $j; break; }
                if ($i === null) $i = $idx[$sem($nome)] ?? null;
            }
            else {
                $cod = codigo_franquia((string)$l['codigo']);
                foreach (RQ_LOJA_NOMES as $c => $ns) if (in_array($nome, $ns, true)) $cod = (string)$c;
                if ($cod && isset(SGP_TIMES[$cod])) $i = $idx[rq_norm(SGP_TIMES[$cod])] ?? null;
            }
        }
        if ($i === null) { $fora += $n; continue; }
        $c = $x['produto'] === 'med' ? [2, 3] : [4, 5];
        foreach ($c as $k) $d['lojas'][$i][$k] = (float)$d['lojas'][$i][$k] + $n;
        $d['lojas'][$i][6] = (float)$d['lojas'][$i][6] + $n; $add += $n; $pend += (int)$x['p'];
        if ($d['total']) { foreach ($c as $k) $d['total'][$k] = (float)$d['total'][$k] + $n; $d['total'][6] = (float)$d['total'][6] + $n; }
        foreach ($d['coord'] as &$co) if (strtoupper(trim((string)$co[0])) === strtoupper(trim((string)$d['lojas'][$i][0]))) { foreach ($c as $k) $co[$k] = (float)$co[$k] + $n; $co[6] = (float)$co[6] + $n; }
        unset($co);
    }
    // projeção e diária de novo, com os dias úteis da planilha
    $du = (int)$d['du']; $dp = (int)$d['dp'];
    $refaz = function (&$l) use ($du, $dp) { $meta = (float)$l[7]; $soma = (float)$l[6];
        if ($meta > 0 && $dp > 0) $l[8] = round($soma / $dp * $du / $meta, 6);
        if ($meta > 0 && $du > $dp) $l[9] = round(max(0, $meta - $soma) / ($du - $dp), 6); };
    if ($add) { foreach ($d['lojas'] as &$l) $refaz($l); unset($l); foreach ($d['coord'] as &$l) $refaz($l); unset($l); if ($d['total']) $refaz($d['total']); }
    $d['app'] = ['corte' => $corte, 'somados' => $add, 'pendentes' => $pend, 'sem_time' => $fora, 'sem_produto' => $semProd];
    return $d;
}
// quem valida os seguros: superintendente e Master
function seguros_valida($me) { return nivel_n($me['nivel']) >= nivel_n('superintendente'); }
/* ---------- Painel FAM + MED pelo BI (27/10/2026) ----------
   A exportação do "Extrator Produção Seguros" do BI (Franquia · Produto Seguro · Consultor · Qtd Seguro Digitado · Qtd Seguro Aprovado)
   vira o mesmo painel da planilha: Digitado = Qtd Seguro Digitado; Formalizado = Qtd Seguro Aprovado. As metas de cada time e os dias úteis
   ficam cadastrados no Joy 360 (Seguros › Metas de seguros), mês a mês. As vendas das lojas Joy vêm na franquia-mãe: vão para o time Joy pelo consultor. */
/* Dias úteis (03/11/2026): calendário único em Dados › Dias úteis do mês (sistema, chave dias_uteis).
   Mês sem calendário salvo: segunda a sexta menos os feriados nacionais (com Carnaval, Sexta-feira Santa e Corpus Christi) e São Jorge (RJ). */
function du_feriados_padrao($ano)
{
    $a = $ano % 19; $b = intdiv($ano, 100); $c = $ano % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $pm = intdiv($h + $l - 7 * $m + 114, 31); $pd = (($h + $l - 7 * $m + 114) % 31) + 1;
    $pascoa = mktime(12, 0, 0, $pm, $pd, $ano); $mais = function ($n) use ($pascoa) { return date('Y-m-d', $pascoa + $n * 86400); };
    return [$ano . '-01-01', $mais(-48), $mais(-47), $mais(-2), $ano . '-04-21', $ano . '-04-23', $ano . '-05-01', $mais(60), $ano . '-09-07', $ano . '-10-12', $ano . '-11-02', $ano . '-11-15', $ano . '-11-20', $ano . '-12-25'];
}
function du_fora($mes)
{
    static $cal = null;
    if ($cal === null) { try { $cal = json_decode((string)db()->query("SELECT valor FROM sistema WHERE chave = 'dias_uteis'")->fetchColumn(), true); } catch (Throwable $e) { $cal = null; } if (!is_array($cal)) $cal = []; }
    if (isset($cal[$mes]['fora']) && is_array($cal[$mes]['fora'])) return $cal[$mes]['fora'];
    return array_values(array_filter(du_feriados_padrao((int)substr($mes, 0, 4)), function ($d) use ($mes) { return substr($d, 0, 7) === $mes; }));
}
function sgp_dias_uteis($mes, $feriados, $ate = null)
{
    $feriados = array_merge((array)$feriados, du_fora($mes));   // o calendário de dias úteis vale para tudo
    $n = 0; $fim = date('Y-m-t', strtotime($mes . '-01'));
    if ($ate !== null && $ate < $fim) $fim = $ate;
    for ($d = $mes . '-01'; $d <= $fim; $d = date('Y-m-d', strtotime($d . ' +1 day'))) if ((int)date('N', strtotime($d)) <= 5 && !in_array($d, $feriados, true)) $n++;
    return $n;
}
function sgp_metas_todas() { try { $s = db()->prepare('SELECT valor FROM sistema WHERE chave = ?'); $s->execute(['sgp_metas']); $v = json_decode((string)$s->fetchColumn(), true); return is_array($v) ? $v : []; } catch (Throwable $e) { return []; } }
// times a partir da última planilha Racional de metas enviada (regional, nome, meta e coordenadoras)
function sgp_cfg_inicial($perfis)
{
    $ctx = rq_ctx($perfis); $times = []; $coord = [];
    $row = db()->query("SELECT dados FROM parcial_seguros ORDER BY id DESC LIMIT 1")->fetch();
    $d = $row ? json_decode($row['dados'], true) : null;
    $porNome = []; foreach (SGP_TIMES as $c => $n) $porNome[rq_norm($n)] = (string)$c;
    $lista = $d && !empty($d['lojas']) ? $d['lojas'] : array_map(function ($n) { return ['', $n, 0, 0, 0, 0, 0, 0, null, 0]; }, array_values(SGP_TIMES));
    foreach ($lista as $l) {
        $nome = trim((string)$l[1]); $nn = rq_norm($nome); $cod = null; $joy = null;
        if (!preg_match('/\bjoy\b/', $nn) && isset($porNome[$nn])) $cod = $porNome[$nn];
        else foreach ($ctx['sats'] as $sat) if (strpos($nn, $sat['chave']) !== false) { $cod = (string)$sat['mae']; $joy = $sat['loja_id'] ? (int)$sat['loja_id'] : null; break; }
        $times[] = ['nome' => $nome, 'regional' => strtoupper(trim((string)$l[0])), 'cod' => $cod, 'joy' => $joy, 'meta' => (float)($l[7] ?? 0)];
    }
    if ($d) foreach ($d['coord'] ?? [] as $c) $coord[strtoupper(trim((string)$c[0]))] = trim((string)$c[1]);
    return ['feriados' => [], 'du' => null, 'times' => $times, 'coord' => $coord];
}
// metas do mês: as cadastradas; sem cadastro, copia as do último mês cadastrado (ou da última planilha)
function sgp_cfg($mes, $perfis)
{
    $todas = sgp_metas_todas();
    if (isset($todas[$mes])) return $todas[$mes] + ['copiada_de' => null];
    $ant = array_filter(array_keys($todas), function ($m) use ($mes) { return $m < $mes; }); rsort($ant);
    if ($ant) { $c = $todas[$ant[0]]; $c['feriados'] = []; $c['du'] = null; return $c + ['copiada_de' => $ant[0]]; }
    return sgp_cfg_inicial($perfis) + ['copiada_de' => 'planilha'];
}
// lê a exportação do BI: linhas [franquia, produto, consultor, digitado, aprovado]
function sgp_bi_linhas($g)
{
    $h = null;
    foreach ($g as $i => $l) { $n = array_map(function ($v) { return rq_norm((string)$v); }, $l); if (in_array('franquia', $n, true) && in_array('produto seguro', $n, true)) { $h = $i; $cab = $n; break; } if ($i > 15) break; }
    if ($h === null) falha('Esta planilha não é a exportação do Extrator Produção Seguros do BI (faltam as colunas Franquia e Produto Seguro).');
    if (in_array('qtd contrato', $cab, true) && !preg_grep('/digitado/', $cab)) falha('Esta é a exportação de fechamento do mês (Qtd Contrato e Qtd Seguro). Use o botão Enviar fechamento do mês.');
    $col = function ($re) use ($cab) { foreach ($cab as $j => $t) if (preg_match($re, $t)) return $j; return null; };
    $cF = $col('/^franquia$/'); $cP = $col('/^produto seguro$/'); $cC = $col('/^consultor$/'); $cD = $col('/digitado/'); $cA = $col('/aprovado/'); $cT = $col('/^data digitacao$/');
    if ($cC === null) falha('A exportação veio sem a coluna Consultor. No BI, em Dimensões, marque Franquia, Consultor e Produto Seguro juntas e exporte de novo.');
    if ($cD === null || $cA === null) falha('A exportação veio sem Qtd Seguro Digitado e Qtd Seguro Aprovado. No BI, em Métricas, marque as duas e exporte de novo.');
    $out = [];
    for ($i = $h + 1; $i < count($g); $i++) {
        $l = $g[$i]; $f = trim(str_replace("\xC2\xA0", ' ', (string)($l[$cF] ?? '')));
        if ($cT !== null && rq_norm((string)($l[$cT] ?? '')) === 'total') break;
        if ($f === '' || rq_norm($f) === 'total' || stripos($f, 'filtros aplicados') === 0) break;
        $x = [preg_replace('/\s+/', ' ', $f), trim((string)($l[$cP] ?? '')), preg_replace('/\s+/', ' ', trim((string)($l[$cC] ?? ''))), (float)str_replace(',', '.', (string)($l[$cD] ?? 0)), (float)str_replace(',', '.', (string)($l[$cA] ?? 0))];
        if ($cT !== null) { $dt = sgp_data($l[$cT] ?? ''); if (!$dt) continue; $x[] = $dt; }   // formato com Data Digitação: o mês inteiro, dia a dia
        $out[] = $x;
    }
    if (!$out) falha('A exportação do BI veio vazia.');
    return $out;
}
// monta o painel (mesmo formato da planilha) com as linhas do BI e as metas do mês
function sgp_montar($linhas, $mes, $perfis)
{
    $cfg = sgp_cfg($mes, $perfis); $ctx = rq_ctx($perfis);
    $fer = $cfg['feriados'] ?? [];
    $du = (int)($cfg['du'] ?? 0) ?: sgp_dias_uteis($mes, $fer);
    $ontem = date('Y-m-d', strtotime('-1 day'));
    $dp = $mes < date('Y-m') ? $du : min($du, sgp_dias_uteis($mes, $fer, $ontem));   // o BI traz até a última atualização: conta os dias úteis até ontem
    $prod = function ($p) { $p = rq_norm($p); return strpos($p, 'med') !== false ? 'MED' : (strpos($p, 'familiar') !== false || strpos($p, 'fam') !== false ? 'FAM' : null); };
    $tIdx = []; $tJoy = [];
    foreach ($cfg['times'] as $i => $t) { if (!empty($t['joy'])) $tJoy[(int)$t['joy']] = $i; elseif (!empty($t['cod'])) $tIdx[(string)$t['cod']] = $i; }
    // consultor de loja Joy (pela lista fixa e pelo cadastro): a venda vai para o time Joy, se a franquia for a mãe dessa Joy
    $joyDe = function ($cons, $cod) use ($ctx) { if (($f = sg_joy_fixo($cons, $ctx)) !== null) return $f; foreach ($ctx['sats'] as $sat) { if ((string)$sat['mae'] !== $cod || !$sat['loja_id']) continue; foreach ($sat['nomes'] as $n) if (rq_mesmo_nome($n, $cons)) return (int)$sat['loja_id']; } return null; };
    $soma = []; $semTime = []; $bL = []; $bF = [];
    foreach ($linhas as [$fr, $pr, $cons, $dig, $apr]) {
        $p = $prod($pr); if (!$p) continue;
        $cod = codigo_franquia($fr); $j = $joyDe($cons, $cod);
        $i = $j !== null && isset($tJoy[$j]) ? $tJoy[$j] : ($tIdx[$cod] ?? null);
        if ($i === null) { $k = $fr; $semTime[$k] = ($semTime[$k] ?? 0) + $apr; }
        else { $soma[$i][$p . 'd'] = ($soma[$i][$p . 'd'] ?? 0) + $dig; $soma[$i][$p . 'a'] = ($soma[$i][$p . 'a'] ?? 0) + $apr; }
        $pn = $p === 'MED' ? 'Bmg MED' : 'Vida Familiar';
        $bL[$fr . '|' . $pn] = [$fr, $pn, ($bL[$fr . '|' . $pn][2] ?? 0) + $dig, ($bL[$fr . '|' . $pn][3] ?? 0) + $apr];
        $bF[$cons . '|' . $pn] = [$cons, $pn, ($bF[$cons . '|' . $pn][2] ?? 0) + $dig, ($bF[$cons . '|' . $pn][3] ?? 0) + $apr];
    }
    $linha = function ($reg, $nome, $md, $ma, $fd, $fa, $meta) use ($du, $dp) {
        $s = $ma + $fa;
        $proj = $meta > 0 && $dp > 0 ? round($s / $dp * $du / $meta, 6) : null;
        $diaria = $du - $dp > 0 ? round(max(0, $meta - $s) / ($du - $dp), 6) : 0;
        return [$reg, $nome, $md, $ma, $fd, $fa, $s, $meta, $proj, $diaria];
    };
    $lojas = []; $porReg = [];
    foreach ($cfg['times'] as $i => $t) {
        $x = $soma[$i] ?? []; $meta = (float)($t['meta'] ?? 0); $reg = strtoupper((string)$t['regional']);
        $lojas[] = $linha($reg, $t['nome'], $x['MEDd'] ?? 0, $x['MEDa'] ?? 0, $x['FAMd'] ?? 0, $x['FAMa'] ?? 0, $meta);
        foreach (['MEDd', 'MEDa', 'FAMd', 'FAMa'] as $k) $porReg[$reg][$k] = ($porReg[$reg][$k] ?? 0) + ($x[$k] ?? 0);
        $porReg[$reg]['meta'] = ($porReg[$reg]['meta'] ?? 0) + $meta;
    }
    ksort($porReg); $coord = []; $tot = ['MEDd' => 0, 'MEDa' => 0, 'FAMd' => 0, 'FAMa' => 0, 'meta' => 0];
    foreach ($porReg as $reg => $x) {
        $coord[] = $linha($reg, ($cfg['coord'][$reg] ?? '') ?: $reg, $x['MEDd'], $x['MEDa'], $x['FAMd'], $x['FAMa'], $x['meta']);
        foreach ($tot as $k => $v) $tot[$k] += $x[$k];
    }
    return ['du' => $du, 'dp' => $dp, 'coord' => $coord, 'lojas' => $lojas, 'total' => $linha('', 'Total', $tot['MEDd'], $tot['MEDa'], $tot['FAMd'], $tot['FAMa'], $tot['meta']),
        'bruto_lojas' => array_values($bL), 'bruto_feras' => array_values($bF), 'fonte' => 'bi', 'bi' => $linhas, 'sem_time' => $semTime, 'feriados' => $fer];
}
/* ---------- Seguros › Produção do dia (27/10/2026) ----------
   Mesma exportação do Extrator Produção Seguros, filtrada por um dia (Data Digitação = o dia; o BI escreve "dt_adesao é DD/MM/AAAA").
   Por time (com as lojas Joy separadas pelo consultor) e por fera: Digitado e Aprovado MED e FAM; Soma = aprovado MED + FAM;
   Diária = a diária do time no Painel FAM + MED do mês (o que falta da meta ÷ dias úteis que faltam); % Diária = Soma ÷ Diária. */
function sgp_bi_dia($g)
{
    foreach ($g as $l) foreach ($l as $v) if (preg_match('/dt_adesao\s+(?:é|e|is)\s+(\d{2})\/(\d{2})\/(\d{4})/iu', (string)$v, $m)) return "$m[3]-$m[2]-$m[1]";
    return null;
}
// data da coluna Data Digitação: número de série do Excel, dd/mm/aaaa ou aaaa-mm-dd
function sgp_data($v)
{
    $v = trim((string)$v);
    if (preg_match('/^\d{5}(\.\d+)?$/', $v)) return date('Y-m-d', strtotime('1899-12-30 +' . (int)$v . ' days'));
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})/', $v, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) return "$m[1]-$m[2]-$m[3]";
    return null;
}
// exportação com Data Digitação (o mês inteiro, dia a dia): grava a Produção de cada dia (com a diária daquele dia)
// e, se for do mês atual, atualiza também o Painel FAM + MED do mês (a soma dos dias)
function sgp_gravar_mes_dias($linhas, $arquivo, $uid, $perfis)
{
    $ctx = rq_ctx($perfis); $porMes = [];
    foreach ($linhas as $l) if (!empty($l[5])) $porMes[substr($l[5], 0, 7)][$l[5]][] = array_slice($l, 0, 5);
    if (!$porMes) falha('A exportação não tem a Data Digitação preenchida.');
    $prod = function ($p) { $p = rq_norm($p); return strpos($p, 'med') !== false ? 'MED' : (strpos($p, 'familiar') !== false || strpos($p, 'fam') !== false ? 'FAM' : null); };
    $res = ['dias' => 0, 'painel' => false, 'digitado' => 0, 'aprovado' => 0, 'meses' => array_keys($porMes), 'sem_time' => []];
    foreach ($porMes as $mes => $dias) {
        ksort($dias);
        $cfg = sgp_cfg($mes, $perfis); $fer = $cfg['feriados'] ?? [];
        $du = (int)($cfg['du'] ?? 0) ?: sgp_dias_uteis($mes, $fer);
        $tIdx = []; $tJoy = [];
        foreach ($cfg['times'] as $i => $t) { if (!empty($t['joy'])) $tJoy[(int)$t['joy']] = $i; elseif (!empty($t['cod'])) $tIdx[(string)$t['cod']] = $i; }
        $timeDe = function ($fr, $cons) use ($ctx, $tIdx, $tJoy) { $cod = codigo_franquia($fr);
            if (($f = sg_joy_fixo($cons, $ctx)) !== null && isset($tJoy[$f])) return $tJoy[$f];
            foreach ($ctx['sats'] as $sat) { if ((string)$sat['mae'] !== $cod || !$sat['loja_id'] || !isset($tJoy[(int)$sat['loja_id']])) continue; foreach ($sat['nomes'] as $n) if (rq_mesmo_nome($n, $cons)) return $tJoy[(int)$sat['loja_id']]; }
            return $tIdx[$cod] ?? null; };
        $acum = [];
        foreach ($dias as $dia => $ls) {
            // diária do dia = (meta − aprovados antes do dia) ÷ dias úteis que faltam contando o dia
            $antes = sgp_dias_uteis($mes, $fer, date('Y-m-d', strtotime($dia . ' -1 day')));
            $falta = max(1, $du - $antes);
            $dr = []; foreach ($cfg['times'] as $i => $t) $dr[rq_norm($t['nome'])] = max(0, (float)($t['meta'] ?? 0) - ($acum[$i] ?? 0)) / $falta;
            $r = sgp_gravar_dia($ls, $dia, $arquivo, $uid, $perfis, $dr);
            foreach ($ls as [$fr, $pr, $cons, $dig, $apr]) { if (!$prod($pr)) continue; $i = $timeDe($fr, $cons); if ($i !== null) $acum[$i] = ($acum[$i] ?? 0) + $apr; }
            $res['dias']++; $res['digitado'] += $r['digitado']; $res['aprovado'] += $r['aprovado']; $res['ultimo_dia'] = $dia;
            foreach ($r['sem_time'] as $k => $v) $res['sem_time'][$k] = ($res['sem_time'][$k] ?? 0) + $v;
        }
        if ($mes === date('Y-m')) { $todas = []; foreach ($dias as $ls) foreach ($ls as $l) $todas[] = $l; sgp_gravar_bi($todas, $arquivo, $uid, $perfis); $res['painel'] = true; }
    }
    return $res + ['producao_do_mes' => true];
}
function sgp_montar_dia($linhas, $dia, $perfis, $diariaFixa = null)
{
    $mes = substr($dia, 0, 7); $cfg = sgp_cfg($mes, $perfis); $ctx = rq_ctx($perfis);
    $prod = function ($p) { $p = rq_norm($p); return strpos($p, 'med') !== false ? 'MED' : (strpos($p, 'familiar') !== false || strpos($p, 'fam') !== false ? 'FAM' : null); };
    $tIdx = []; $tJoy = [];
    foreach ($cfg['times'] as $i => $t) { if (!empty($t['joy'])) $tJoy[(int)$t['joy']] = $i; elseif (!empty($t['cod'])) $tIdx[(string)$t['cod']] = $i; }
    $joyDe = function ($cons, $cod) use ($ctx) { if (($f = sg_joy_fixo($cons, $ctx)) !== null) return $f; foreach ($ctx['sats'] as $sat) { if ((string)$sat['mae'] !== $cod || !$sat['loja_id']) continue; foreach ($sat['nomes'] as $n) if (rq_mesmo_nome($n, $cons)) return (int)$sat['loja_id']; } return null; };
    // diária de cada time: a do Painel FAM + MED do mês (a última atualização)
    $diaria = [];
    $s = db()->prepare('SELECT dados FROM parcial_seguros WHERE criado_em >= ? AND criado_em < ? ORDER BY id DESC LIMIT 1'); $s->execute([$mes . '-01', date('Y-m-01', strtotime($mes . '-01 +1 month'))]);
    if ($row = $s->fetch()) { $p = json_decode($row['dados'], true) ?: []; foreach ($p['lojas'] ?? [] as $l) $diaria[rq_norm((string)$l[1])] = (float)($l[9] ?? 0); }
    if (is_array($diariaFixa)) $diaria = $diariaFixa;   // calculada para o próprio dia (exportação do mês dia a dia)
    $soma = []; $semTime = []; $feras = [];
    foreach ($linhas as [$fr, $pr, $cons, $dig, $apr]) {
        $p = $prod($pr); if (!$p) continue;
        $cod = codigo_franquia($fr); $j = $joyDe($cons, $cod);
        $i = $j !== null && isset($tJoy[$j]) ? $tJoy[$j] : ($tIdx[$cod] ?? null);
        if ($i === null) $semTime[$fr] = ($semTime[$fr] ?? 0) + $dig;
        else { $soma[$i][$p . 'd'] = ($soma[$i][$p . 'd'] ?? 0) + $dig; $soma[$i][$p . 'a'] = ($soma[$i][$p . 'a'] ?? 0) + $apr; }
        $k = rq_norm($cons) . '|' . $i;
        if (!isset($feras[$k])) $feras[$k] = ['nome' => $cons, 'time' => $i === null ? $fr : $cfg['times'][$i]['nome'], 'regional' => $i === null ? '' : strtoupper((string)$cfg['times'][$i]['regional']), 'MEDd' => 0, 'MEDa' => 0, 'FAMd' => 0, 'FAMa' => 0];
        $feras[$k][$p . 'd'] += $dig; $feras[$k][$p . 'a'] += $apr;
    }
    $linha = function ($reg, $nome, $md, $ma, $fd, $fa, $dr) { $s = $ma + $fa; return [$reg, $nome, $md, $ma, $fd, $fa, $s, round($dr, 6), $dr > 0 ? round($s / $dr, 6) : null]; };
    $lojas = []; $porReg = [];
    foreach ($cfg['times'] as $i => $t) {
        $x = $soma[$i] ?? []; $reg = strtoupper((string)$t['regional']); $dr = $diaria[rq_norm($t['nome'])] ?? 0;
        if ($diaria && $dr < 1) $dr = 1;   // meta mínima: 1 seguro por dia (28/10/2026)
        $lojas[] = $linha($reg, $t['nome'], $x['MEDd'] ?? 0, $x['MEDa'] ?? 0, $x['FAMd'] ?? 0, $x['FAMa'] ?? 0, $dr);
        foreach (['MEDd', 'MEDa', 'FAMd', 'FAMa'] as $k) $porReg[$reg][$k] = ($porReg[$reg][$k] ?? 0) + ($x[$k] ?? 0);
        $porReg[$reg]['dr'] = ($porReg[$reg]['dr'] ?? 0) + $dr;
    }
    ksort($porReg); $coord = []; $tot = ['MEDd' => 0, 'MEDa' => 0, 'FAMd' => 0, 'FAMa' => 0, 'dr' => 0];
    foreach ($porReg as $reg => $x) { $coord[] = $linha($reg, ($cfg['coord'][$reg] ?? '') ?: $reg, $x['MEDd'], $x['MEDa'], $x['FAMd'], $x['FAMa'], $x['dr']); foreach ($tot as $k => $v) $tot[$k] += $x[$k]; }
    $fs = array_values(array_map(function ($f) { return [$f['regional'], $f['time'], $f['nome'], $f['MEDd'], $f['MEDa'], $f['FAMd'], $f['FAMa']]; }, $feras));
    return ['dia' => $dia, 'coord' => $coord, 'lojas' => $lojas, 'total' => $linha('', 'Total', $tot['MEDd'], $tot['MEDa'], $tot['FAMd'], $tot['FAMa'], $tot['dr']), 'feras' => $fs, 'sem_time' => $semTime, 'tem_diaria' => (bool)$diaria, 'diaria_do_dia' => is_array($diariaFixa), 'bi' => $linhas];
}
// Produção do dia: diária mínima de 1 seguro para cada time (e a da regional/total = soma dos times). Vale também para os dias já guardados.
function sgd_meta_minima($d)
{
    if (empty($d['tem_diaria']) || empty($d['lojas'])) return $d;
    $pct = function (&$l) { $l[8] = $l[7] > 0 ? round($l[6] / $l[7], 6) : null; };
    $porReg = []; $tot = 0;
    foreach ($d['lojas'] as &$l) { if ((float)$l[7] < 1) { $l[7] = 1; $pct($l); } $r = strtoupper(trim((string)$l[0])); $porReg[$r] = ($porReg[$r] ?? 0) + $l[7]; $tot += $l[7]; }
    unset($l);
    if (!isset($d['coord'])) $d['coord'] = [];
    foreach ($d['coord'] as &$c) { $r = strtoupper(trim((string)$c[0])); if (isset($porReg[$r])) { $c[7] = round($porReg[$r], 6); $pct($c); } }
    unset($c);
    if (!empty($d['total'])) { $d['total'][7] = round($tot, 6); $pct($d['total']); }
    return $d;
}
function sgp_gravar_dia($linhas, $dia, $arquivo, $uid, $perfis, $diaria = null)
{
    $out = sgp_montar_dia($linhas, $dia, $perfis, $diaria); $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM sgp_dia WHERE dia = ?')->execute([$dia]);
    $pdo->prepare('INSERT INTO sgp_dia (dia, dados, arquivo, criado_em, criado_por) VALUES (?, ?, ?, ?, ?)')->execute([$dia, json_encode($out, JSON_UNESCAPED_UNICODE), texto($arquivo, 150), agora(), $uid]);
    $pdo->prepare('DELETE FROM sgp_dia WHERE dia < ?')->execute([date('Y-m-d', strtotime('-120 days'))]);
    $pdo->commit();
    $t = $out['total'];
    return ['dia' => $dia, 'linhas' => count($linhas), 'digitado' => $t[2] + $t[4], 'aprovado' => $t[6], 'diaria' => $t[7], 'pct' => $t[8], 'sem_time' => $out['sem_time'], 'producao_do_dia' => true];
}
/* ---------- Seguros › Fechamento do mês (03/11/2026) ----------
   Exportação do BI usada no fechamento: Consultor · Franquia · Produto Seguro · Data Digitação · Qtd Contrato · Qtd Seguro
   (filtro "Mês/Ano - Produção", ex.: de_ano_mes_curto é out/26). Qtd Contrato = Digitado; Qtd Seguro = Formalizado.
   Vira o painel FAM + MED do mês fechado (dias úteis todos percorridos), no lugar da última parcial daquele mês. */
function sgp_fechamento_linhas($g)
{
    $h = null;
    foreach ($g as $i => $l) { $n = array_map(function ($v) { return rq_norm((string)$v); }, $l); if (in_array('franquia', $n, true) && in_array('qtd contrato', $n, true)) { $h = $i; $cab = $n; break; } if ($i > 15) break; }
    if ($h === null) falha('Esta planilha não é a exportação de fechamento (faltam as colunas Franquia e Qtd Contrato). Para a parcial do dia a dia, use Enviar exportação do BI.');
    $col = function ($re) use ($cab) { foreach ($cab as $j => $t) if (preg_match($re, $t)) return $j; return null; };
    $cF = $col('/^franquia$/'); $cP = $col('/^produto seguro$/'); $cC = $col('/^consultor$/'); $cQc = $col('/^qtd contrato$/'); $cQs = $col('/^qtd seguro$/');
    if ($cP === null || $cC === null || $cQs === null) falha('A exportação de fechamento precisa das colunas Consultor, Franquia, Produto Seguro, Qtd Contrato e Qtd Seguro.');
    $soma = [];
    for ($i = $h + 1; $i < count($g); $i++) {
        $l = $g[$i]; $f = trim(str_replace("\xC2\xA0", ' ', (string)($l[$cF] ?? ''))); $c0 = rq_norm((string)($l[$cC] ?? ''));
        if ($c0 === 'total' || rq_norm($f) === 'total' || stripos($c0, 'filtros aplicados') === 0 || stripos($f, 'filtros aplicados') === 0) break;
        if ($f === '') continue;
        $k = preg_replace('/\s+/', ' ', $f) . '|' . trim((string)($l[$cP] ?? '')) . '|' . preg_replace('/\s+/', ' ', trim((string)($l[$cC] ?? '')));
        $soma[$k] = ($soma[$k] ?? [0, 0]);
        $soma[$k][0] += (float)str_replace(',', '.', (string)($l[$cQc] ?? 0)); $soma[$k][1] += (float)str_replace(',', '.', (string)($l[$cQs] ?? 0));
    }
    $out = []; foreach ($soma as $k => [$d, $a]) { [$fr, $pr, $cons] = explode('|', $k, 3); $out[] = [$fr, $pr, $cons, $d, $a]; }
    if (!$out) falha('A exportação de fechamento veio vazia.');
    return $out;
}
// mês do filtro "de_ano_mes_curto é out/26" (ou null)
function sgp_fechamento_mes($g)
{
    $m3 = ['jan' => 1, 'fev' => 2, 'mar' => 3, 'abr' => 4, 'mai' => 5, 'jun' => 6, 'jul' => 7, 'ago' => 8, 'set' => 9, 'out' => 10, 'nov' => 11, 'dez' => 12];
    foreach ($g as $l) foreach ($l as $v) if (preg_match('/de_ano_mes_curto\s+(?:é|e|is)\s+([a-z]{3})\/(\d{2})/iu', (string)$v, $m) && isset($m3[strtolower($m[1])])) return sprintf('20%02d-%02d', (int)$m[2], $m3[strtolower($m[1])]);
    return null;
}
function sgp_gravar_fechamento($linhas, $mes, $arquivo, $uid, $perfis)
{
    $out = sgp_montar($linhas, $mes, $perfis);
    $out['fonte'] = 'fechamento'; $out['fechado_em'] = str_replace(' ', 'T', agora());
    // o painel é guardado no mês dele (mês anterior: no último dia do mês, para continuar aparecendo como aquele mês)
    $quando = $mes < date('Y-m') ? date('Y-m-t', strtotime($mes . '-01')) . ' 23:59:59' : agora();
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO parcial_seguros (dados, arquivo, criado_em, criado_por) VALUES (?, ?, ?, ?)')->execute([json_encode($out, JSON_UNESCAPED_UNICODE), texto($arquivo, 150), $quando, $uid]);
    $novo = (int)$pdo->lastInsertId();
    $pdo->prepare('DELETE FROM parcial_seguros WHERE id <> ? AND criado_em >= ? AND criado_em < ?')->execute([$novo, $mes . '-01', date('Y-m-01', strtotime($mes . '-01 +1 month'))]);
    $pdo->commit();
    $t = $out['total'];
    return ['mes' => $mes, 'linhas' => count($linhas), 'digitado' => $t[2] + $t[4], 'aprovado' => $t[6], 'meta' => $t[7], 'projecao' => $t[8], 'du' => $out['du'], 'dp' => $out['dp'], 'sem_time' => $out['sem_time']];
}
function sgp_gravar_bi($linhas, $arquivo, $uid, $perfis)
{
    $mes = date('Y-m'); $out = sgp_montar($linhas, $mes, $perfis);
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO parcial_seguros (dados, arquivo, criado_em, criado_por) VALUES (?, ?, ?, ?)')->execute([json_encode($out, JSON_UNESCAPED_UNICODE), texto($arquivo, 150), agora(), $uid]);
    $novo = (int)$pdo->lastInsertId();
    $pdo->prepare('DELETE FROM parcial_seguros WHERE id <> ? AND criado_em >= ? AND criado_em < ?')->execute([$novo, $mes . '-01', date('Y-m-01', strtotime($mes . '-01 +1 month'))]);
    $pdo->commit();
    $t = $out['total'];
    return ['linhas' => count($linhas), 'digitado' => $t[2] + $t[4], 'aprovado' => $t[6], 'meta' => $t[7], 'projecao' => $t[8], 'du' => $out['du'], 'dp' => $out['dp'], 'sem_time' => $out['sem_time']];
}
function oportunidade_publica($r)
{
    return ['id' => (int)$r['id'], 'tipo' => $r['tipo'], 'cpf' => $r['cpf'], 'nome_cliente' => $r['nome_cliente'], 'telefone' => $r['telefone'],
        'motivo' => $r['motivo'] ?? null,
        'fase' => isset($r['fase']) && $r['fase'] !== null ? (int)$r['fase'] : null,
        'valor' => isset($r['valor']) && $r['valor'] !== null ? round((float)$r['valor'], 2) : null,
        'observacao' => $r['observacao'], 'consultor_id' => (string)$r['consultor_id'], 'data_insercao' => $r['data_insercao'],
        'criado_por' => (string)$r['criado_por'], 'criado_em' => str_replace(' ', 'T', (string)$r['criado_em'])];
}
// nome de cada pessoa (inclusive de fora da equipe de quem está vendo), para mostrar quem fez o contato
function nome_pessoa($id)
{
    static $nomes = null;
    if ($nomes === null) { $nomes = []; foreach (db()->query('SELECT id, nome, ativo FROM perfis')->fetchAll() as $p) $nomes[(int)$p['id']] = $p['nome'] . ((int)$p['ativo'] ? '' : ' (desligado)'); }
    return $id === null ? null : ($nomes[(int)$id] ?? null);
}
function acion_publico($r)
{
    $r['consultor_nome'] = nome_pessoa($r['consultor_id']); $r['atualizado_por_nome'] = nome_pessoa($r['atualizado_por'] ?? null);
    foreach (['consultor_id', 'atualizado_por'] as $k) $r[$k] = $r[$k] === null ? null : (string)$r[$k];
    $r['id'] = (int)$r['id'];
    foreach (['fase_importada', 'peso_fase', 'perdido'] as $k) if (array_key_exists($k, $r) && $r[$k] !== null) $r[$k] = (int)$r[$k];
    if (array_key_exists('valor', $r)) $r['valor'] = $r['valor'] === null ? null : round((float)$r['valor'], 2);
    if (array_key_exists('valor_informado', $r)) $r['valor_informado'] = $r['valor_informado'] === null ? null : round((float)$r['valor_informado'], 2);
    if (isset($r['fase'])) { $r['fase'] = (int)$r['fase']; $r['posicao'] = (int)$r['posicao']; $r['total_contatos'] = (int)$r['total_contatos']; }
    foreach (['criado_em', 'atualizado_em'] as $k) $r[$k] = str_replace(' ', 'T', (string)$r[$k]);
    return $r;
}
function consultar_acionamentos($ids, $f, $so_ultimo, $extra = '', $params_extra = [], $ordem = 't.data_contato DESC, t.id DESC')
{
    if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $where = ["a.consultor_id IN ($ph)"];
    $params = $ids;
    $mapa = ['feitoDe' => 'a.data_contato >= ?', 'feitoAte' => 'a.data_contato <= ?', 'proxDe' => 'a.proximo_contato >= ?', 'proxAte' => 'a.proximo_contato <= ?'];
    foreach ($mapa as $k => $cond) {
        if (!empty($f[$k])) {
            if (!data_valida($f[$k])) falha('Data inválida no filtro.');
            $where[] = $cond; $params[] = $f[$k];
        }
    }
    if ($extra) { $where[] = $extra; $params = array_merge($params, $params_extra); }
    $sql = 'SELECT * FROM (' . SQL_FASE . ' WHERE ' . implode(' AND ', $where) . ') t'
         . ($so_ultimo ? ' WHERE t.posicao = t.total_contatos AND t.fase > 0' : '') . ' ORDER BY ' . $ordem;
    $s = db()->prepare($sql);
    $s->execute($params);
    return dna_conferir_ades(array_map('acion_publico', $s->fetchAll()));
}
// confere a ADE com a Base DNA (achou? status, situação, valores, CPF igual?)
// contratos fechados ($tipo 'fechou') e refins ($tipo 'refin'); dna = null quando não dá para conferir
// (sem ADE, Base DNA vazia ou contrato mais novo que a última extração)
// valores iguais à fórmula da parcial: digitado = líquido + seguro digitado; aprovado = líquido + seguro aprovado
function dna_conferir_ades($rows, $tipo = 'fechou')
{
    $vale = function ($r) use ($tipo) { return !empty($r['ade']) && ($tipo === 'refin' || ($r['resultado'] ?? '') === 'fechou'); };
    $dataDe = function ($r) use ($tipo) { return (string)($tipo === 'refin' ? ($r['data_contrato'] ?? '') : ($r['data_contato'] ?? '')); };
    $ades = [];
    foreach ($rows as $r) if ($vale($r)) { $d = preg_replace('/\D/', '', (string)$r['ade']); if ($d !== '') $ades[$d] = true; }
    if (!$ades) return $rows;
    $pdo = db();
    try { $ate = $pdo->query('SELECT MAX(data_implantacao) FROM dna_base')->fetchColumn() ?: null; } catch (Throwable $e) { $ate = null; }
    if (!$ate) return $rows;
    $achou = [];
    foreach (array_chunk(array_keys($ades), 500) as $ch) {
        $s = $pdo->prepare('SELECT proposta, cpf, data_implantacao, produto, status, situacao, valor, valor_aprovado FROM dna_base WHERE proposta IN (' . implode(',', array_fill(0, count($ch), '?')) . ')');
        $s->execute(array_map('strval', $ch));
        foreach ($s->fetchAll() as $p) $achou[(string)$p['proposta']] = $p;
    }
    foreach ($rows as &$r) {
        if (!$vale($r)) continue;
        $d = preg_replace('/\D/', '', (string)$r['ade']);
        if (isset($achou[$d])) { $p = $achou[$d];
            $vd = $p['valor'] === null ? null : (float)$p['valor']; $va = $p['valor_aprovado'] === null ? null : (float)$p['valor_aprovado'];
            $r['dna'] = ['achou' => true, 'status' => $p['status'], 'situacao' => $p['situacao'], 'produto' => $p['produto'], 'data' => $p['data_implantacao'],
                'valor' => $va !== null && $va > 0 ? $va : $vd, 'valor_digitado' => $vd, 'valor_aprovado' => $va, 'cpf_ok' => !$p['cpf'] || $p['cpf'] === $r['cpf']];
        } else if ($dataDe($r) !== '' && $dataDe($r) <= (string)$ate) $r['dna'] = ['achou' => false, 'ate' => $ate];
    }
    unset($r);
    return $rows;
}
// contrato fechado com valor diferente do DNA: passa a valer o valor da Base DNA (aprovado; se ainda não aprovado, o digitado,
// os dois com seguro, como na parcial). O valor que o fera informou fica guardado em valor_informado e no histórico.
function dna_sincronizar_valores($ids = null)
{
    $pdo = db();
    $sql = "SELECT * FROM acionamentos WHERE resultado = 'fechou' AND ade IS NOT NULL AND ade <> ''";
    $par = [];
    if ($ids !== null) { $ids = array_values(array_filter(array_map('intval', (array)$ids))); if (!$ids) return 0; $sql .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'; $par = $ids; }
    $s = $pdo->prepare($sql); $s->execute($par);
    $n = 0;
    foreach (dna_conferir_ades($s->fetchAll()) as $r) {
        $d = $r['dna'] ?? null;
        if (!$d || !$d['achou'] || !$d['cpf_ok'] || $d['valor'] === null || $d['valor'] <= 0) continue;
        if ($r['valor'] !== null && abs((float)$r['valor'] - $d['valor']) < 0.01) continue;
        $antes = buscar_acionamento($r['id']);
        $pdo->prepare('UPDATE acionamentos SET valor = ?, valor_informado = COALESCE(valor_informado, ?), atualizado_em = ? WHERE id = ?')
            ->execute([round($d['valor'], 2), $antes['valor'], agora(), $r['id']]);
        registrar_historico($r['id'], 'alterou', $antes, buscar_acionamento($r['id']), null);
        $n++;
    }
    return $n;
}
function buscar_acionamento($id)
{
    $s = db()->prepare('SELECT * FROM acionamentos WHERE id = ?');
    $s->execute([(int)$id]);
    return $s->fetch() ?: null;
}
function registrar_historico($acion_id, $acao, $antes, $depois, $uid)
{
    $s = db()->prepare('INSERT INTO historico (acionamento_id, acao, dados_antigos, dados_novos, usuario_id, em) VALUES (?, ?, ?, ?, ?, ?)');
    $s->execute([(int)$acion_id, $acao,
        $antes ? json_encode(acion_publico($antes), JSON_UNESCAPED_UNICODE) : null,
        $depois ? json_encode(acion_publico($depois), JSON_UNESCAPED_UNICODE) : null,
        $uid, agora()]);
}

// Passa toda a carteira (contatos e refins) de uma pessoa para outra, cliente por cliente,
// registrando cada mudança no histórico e na aba Transferências.
function mover_carteira($de, $para, $uid, $motivo)
{
    $pdo = db();
    $s = $pdo->prepare('SELECT cpf FROM acionamentos WHERE consultor_id = ? UNION SELECT cpf FROM refins WHERE consultor_id = ?');
    $s->execute([$de, $de]);
    $cpfs = $s->fetchAll(PDO::FETCH_COLUMN);
    $selA = $pdo->prepare('SELECT * FROM acionamentos WHERE cpf = ? AND consultor_id = ?');
    $selR = $pdo->prepare('SELECT * FROM refins WHERE cpf = ? AND consultor_id = ?');
    $upA = $pdo->prepare('UPDATE acionamentos SET consultor_id = ?, atualizado_em = ?, atualizado_por = ? WHERE id = ?');
    $upR = $pdo->prepare('UPDATE refins SET consultor_id = ?, atualizado_em = ?, atualizado_por = ? WHERE id = ?');
    $log = $pdo->prepare('INSERT INTO transferencias (cpf, nome_cliente, de_id, para_id, feito_por, motivo, registros, em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $t = agora();
    foreach ($cpfs as $cpf) {
        $selA->execute([$cpf, $de]); $as = $selA->fetchAll();
        $selR->execute([$cpf, $de]); $rs = $selR->fetchAll();
        $nome = null;
        foreach (array_merge($as, $rs) as $l) if ($nome === null && $l['nome_cliente']) $nome = $l['nome_cliente'];
        foreach ($as as $antes) { $upA->execute([$para, $t, $uid, $antes['id']]); registrar_historico($antes['id'], 'alterou', $antes, buscar_acionamento($antes['id']), $uid); }
        foreach ($rs as $antes) { $upR->execute([$para, $t, $uid, $antes['id']]); registrar_historico_refin($antes['id'], 'alterou', $antes, buscar_refin($antes['id']), $uid); }
        $log->execute([$cpf, $nome, $de, $para, $uid, $motivo, count($as) + count($rs), $t]);
    }
    return count($cpfs);
}

// Quando um supervisor ativo é ligado a uma loja, ele herda o que ficou guardado na loja:
// a carteira e a equipe dos supervisores desligados daquela loja.
function herdar_loja($novo, $uid)
{
    $p = buscar_perfil($novo);
    if (!$p || $p['nivel'] !== 'supervisor' || !(int)$p['ativo'] || $p['loja_id'] === null) return ['clientes' => 0, 'pessoas' => 0];
    $pdo = db();
    $s = $pdo->prepare("SELECT id, nome FROM perfis WHERE loja_id = ? AND nivel = 'supervisor' AND ativo = 0 AND id <> ?");
    $s->execute([(int)$p['loja_id'], (int)$novo]);
    $l = $pdo->prepare('SELECT nome FROM lojas WHERE id = ?'); $l->execute([(int)$p['loja_id']]);
    $nomeLoja = (string)$l->fetchColumn();
    $clientes = 0; $pessoas = 0;
    foreach ($s->fetchAll() as $antigo) {
        $q = $pdo->prepare('UPDATE perfis SET superior_id = ? WHERE superior_id = ? AND id <> ?');
        $q->execute([(int)$novo, (int)$antigo['id'], (int)$novo]);
        $pessoas += $q->rowCount();
        $clientes += mover_carteira((int)$antigo['id'], (int)$novo, $uid, 'Supervisor desligado: carteira da loja ' . $nomeLoja . ' passada para o novo supervisor');
    }
    return ['clientes' => $clientes, 'pessoas' => $pessoas];
}

// supervisor de uma loja com regional definida responde sempre a essa regional
function regional_da_loja($nivel, $loja)
{
    if ($nivel !== 'supervisor' || $loja === null) return null;
    $s = db()->prepare("SELECT l.regional_id FROM lojas l JOIN perfis p ON p.id = l.regional_id AND p.nivel = 'regional' WHERE l.id = ?");
    $s->execute([(int)$loja]);
    $r = $s->fetchColumn();
    return $r ? (int)$r : null;
}
function loja_valida($v)
{
    if ($v === null || $v === '') return null;
    $s = db()->prepare('SELECT id FROM lojas WHERE id = ?');
    $s->execute([(int)$v]);
    $id = $s->fetchColumn();
    if (!$id) falha('Loja não encontrada.');
    return (int)$id;
}

/* ------------------------------- refins ------------------------------- */
function refin_publico($r)
{
    foreach (['consultor_id', 'criado_por', 'atualizado_por'] as $k) $r[$k] = $r[$k] === null ? null : (string)$r[$k];
    $r['id'] = (int)$r['id'];
    $r['parcelas'] = $r['parcelas'] === null ? null : (int)$r['parcelas'];
    $r['acionamento_id'] = $r['acionamento_id'] === null ? null : (int)$r['acionamento_id'];
    foreach (['criado_em', 'atualizado_em'] as $k) $r[$k] = str_replace(' ', 'T', (string)$r[$k]);
    return $r;
}
function buscar_refin($id)
{
    $s = db()->prepare('SELECT * FROM refins WHERE id = ?');
    $s->execute([(int)$id]);
    return $s->fetch() ?: null;
}
function registrar_historico_refin($refin_id, $acao, $antes, $depois, $uid)
{
    db()->prepare('INSERT INTO historico_refin (refin_id, acao, dados_antigos, dados_novos, usuario_id, em) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([(int)$refin_id, $acao,
            $antes ? json_encode(refin_publico($antes), JSON_UNESCAPED_UNICODE) : null,
            $depois ? json_encode(refin_publico($depois), JSON_UNESCAPED_UNICODE) : null,
            $uid, agora()]);
}

/* ----------------------- validação de hierarquia ----------------------- */
function validar_hierarquia($id, $nivel, $superior_id, $ativo, $atual, $perfis)
{
    if (!in_array($nivel, NIVEIS, true)) falha('Nível inválido.');
    if ($nivel === 'master') $superior_id = null;
    if ($superior_id !== null) {
        if ($id !== null && (int)$superior_id === (int)$id) falha('Uma pessoa não pode ser superior de si mesma.');
        $sup = null;
        foreach ($perfis as $p) if ((int)$p['id'] === (int)$superior_id) $sup = $p;
        if (!$sup || nivel_n($sup['nivel']) <= nivel_n($nivel)) falha('O superior precisa ter um nível acima de ' . NIVEL_NOME[$nivel] . '.');
    }
    if ($atual && $atual['nivel'] === 'master' && (int)$atual['ativo'] && ($nivel !== 'master' || !$ativo)) {
        $outros = 0;
        foreach ($perfis as $p) if ($p['nivel'] === 'master' && (int)$p['ativo'] && (int)$p['id'] !== (int)$atual['id']) $outros++;
        if (!$outros) falha('É preciso manter pelo menos um Master ativo.');
    }
    return $superior_id;
}

/* ------------------------------ entrada ------------------------------ */
/* ------- favorito "Enviar para a Agenda": o DNA (já logado pela pessoa) manda as propostas pagas para cá ------- */
// Chega como formulário (aberto numa aba nova a partir de relatorio.help.com.br) e responde com uma página simples.
// coluna da chave de cada favorito (cada um tem a sua: gerar um não derruba os outros)
function coluna_favorito($tipo)
{
    $m = ['dig' => 'token_dna_dig', 'auto' => 'token_dna_auto', 'ant' => 'token_dna_ant', 'base' => 'token_dna_base', 'nc' => 'token_dna_nc', 'doc' => 'token_dna_doc'];
    return $m[$tipo] ?? 'token_dna';
}
function pagina_favorito($ok, $titulo, $texto)
{
    header('Content-Type: text/html; charset=utf-8');
    if (($_POST['modo'] ?? '') === 'auto') {
        // Envio automático: a resposta abre num quadro escondido dentro do DNA e só avisa o resultado ao favorito (que mostra no aviso do canto da tela)
        header("Content-Security-Policy: frame-ancestors https://relatorio.help.com.br");
        echo '<!doctype html><meta charset="utf-8"><script>parent.postMessage(' . json_encode(['agenda' => 1, 'ok' => (bool)$ok, 'titulo' => $titulo, 'texto' => $texto], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ',"https://relatorio.help.com.br")</script>';
        exit;
    }
    header('X-Frame-Options: DENY');
    $cor = $ok ? '#0E6247' : '#B42318';
    $e = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Agenda · DNA</title>'
        . '<style>body{font-family:system-ui,Segoe UI,Arial,sans-serif;background:#f7f3ef;color:#2b2118;margin:0;display:grid;place-items:center;min-height:100vh}'
        . '.c{background:#fff;border:1px solid #eadfd5;border-radius:14px;padding:28px 32px;max-width:460px;box-shadow:0 6px 24px rgba(0,0,0,.06)}'
        . 'h1{font-size:1.25rem;margin:0 0 8px;color:' . $cor . '}p{margin:0 0 18px;line-height:1.5}a{display:inline-block;background:#E8590C;color:#fff;text-decoration:none;font-weight:600;padding:10px 16px;border-radius:9px}</style></head>'
        . '<body><div class="c"><h1>' . ($ok ? '✓ ' : '') . $e($titulo) . '</h1><p>' . $e($texto) . '</p><a href="./">Abrir a Agenda</a></div></body></html>';
    exit;
}
/* ------- envio automático da base da Reconquista (26/10/2026) -------
   O robô do computador (exporta a base do BI do BMG) manda a planilha direto para cá com a chave gerada na Reconquista
   (sem login na tela). A chave é de um superintendente ou do Master; a base é gravada igual ao "Enviar base". */
// lê .xlsx no servidor (primeira aba, ou a de nome $aba): lista de linhas, cada uma lista de textos
function xlsx_linhas($caminho, $aba = null)
{
    if (!class_exists('ZipArchive')) falha('O servidor não tem a extensão ZIP do PHP ativa (no hPanel: PHP › Extensões › zip).', 500);
    $z = new ZipArchive();
    if ($z->open($caminho) !== true) falha('Arquivo .xlsx inválido.');
    // alguns exportadores (ex.: o Extrator de Seguros do BI) escrevem as tags com prefixo ("<x:row>"): tira o prefixo das tags
    $semPref = function ($x) { return $x === false ? false : preg_replace('/(<\/?)[A-Za-z][\w.-]*:(?=[A-Za-z])/', '$1', preg_replace('/^\xEF\xBB\xBF/', '', $x)); };
    $ss = [];
    if (($x = $semPref($z->getFromName('xl/sharedStrings.xml'))) !== false) {
        $sx = simplexml_load_string($x);
        foreach ($sx->si as $si) { if (isset($si->t)) { $ss[] = (string)$si->t; continue; } $t = ''; foreach ($si->r as $rr) $t .= (string)$rr->t; $ss[] = $t; }
    }
    $wb = simplexml_load_string((string)$semPref($z->getFromName('xl/workbook.xml')));
    $rels = simplexml_load_string((string)$semPref($z->getFromName('xl/_rels/workbook.xml.rels')));
    $alvo = null; $rid = null;
    foreach ($wb->sheets->sheet as $sh) {
        $id = (string)$sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        if ($rid === null) $rid = $id;
        if ($aba !== null && mb_strtolower((string)$sh['name']) === mb_strtolower($aba)) { $rid = $id; break; }
    }
    if ($rels) foreach ($rels->Relationship as $rl) if ((string)$rl['Id'] === $rid) $alvo = (string)$rl['Target'];
    $alvo = $alvo ? (strpos($alvo, '/') === 0 ? ltrim($alvo, '/') : 'xl/' . $alvo) : 'xl/worksheets/sheet1.xml';
    $xml = $semPref($z->getFromName($alvo)); $z->close();
    if ($xml === false) falha('Não achei a aba da planilha.');
    $sheet = simplexml_load_string($xml); $out = [];
    $colIdx = function ($ref) { $l = preg_replace('/\d+/', '', $ref); $n = 0; for ($i = 0; $i < strlen($l); $i++) $n = $n * 26 + (ord($l[$i]) - 64); return $n - 1; };
    foreach ($sheet->sheetData->row as $row) {
        $l = []; $prox = 0;
        foreach ($row->c as $c) {
            $i = isset($c['r']) ? $colIdx((string)$c['r']) : $prox; $prox = $i + 1;
            $t = (string)$c['t']; $v = isset($c->v) ? (string)$c->v : '';
            if ($t === 's') $v = $ss[(int)$v] ?? ''; elseif ($t === 'inlineStr') $v = (string)$c->is->t;
            $l[$i] = $v;
        }
        if ($l) { $m = max(array_keys($l)); $o = []; for ($i = 0; $i <= $m; $i++) $o[] = $l[$i] ?? ''; $out[] = $o; }
    }
    return $out;
}
function csv_linhas($caminho)
{
    $txt = (string)file_get_contents($caminho);
    if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
    $txt = preg_replace('/^\xEF\xBB\xBF/', '', $txt);
    $prim = strtok($txt, "\n"); $sep = substr_count($prim, ';') >= substr_count($prim, ',') ? ';' : ',';
    $out = []; $h = fopen('php://memory', 'r+'); fwrite($h, $txt); rewind($h);
    while (($l = fgetcsv($h, 0, $sep, '"', '\\')) !== false) if (array_filter($l, function ($v) { return trim((string)$v) !== ''; })) $out[] = $l;
    fclose($h); return $out;
}
// planilha do BI (cabeçalho co_adesao + status_cliente_atual) → linhas no formato do "Enviar base" (igual ao lerReconquistaBi da tela)
function rq_bi_linhas($g)
{
    $norm = function ($t) { return strtr(mb_strtolower(trim((string)$t)), ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']); };
    $h = -1; foreach (array_slice($g, 0, 10) as $i => $l) { $cab = array_map($norm, $l); if (in_array('co_adesao', $cab, true) && in_array('status_cliente_atual', $cab, true)) { $h = $i; break; } }
    if ($h < 0) falha('Esta planilha não é a base do BI da Reconquista (faltam as colunas co_adesao e status_cliente_atual).');
    $cab = array_map($norm, $g[$h]); $ix = array_flip($cab);
    $x = function ($l, $k) use ($ix) { return isset($ix[$k]) ? trim(str_replace("\xC2\xA0", ' ', (string)($l[$ix[$k]] ?? ''))) : ''; };
    $num = function ($v) { $v = trim($v); if ($v === '') return null; if (preg_match('/^-?\d{1,3}(\.\d{3})*,\d+$/', $v)) $v = str_replace(',', '.', str_replace('.', '', $v)); return is_numeric($v) ? (float)$v : null; };
    $nd = function ($v) use ($norm) { return $v !== '' && $norm($v) !== 'nao definido' ? $v : ''; };
    $out = [];
    foreach (array_slice($g, $h + 1) as $l) {
        $ad = preg_replace('/\.0$/', '', $x($l, 'co_adesao')); if ($ad === '') continue;
        $out[] = ['adesao' => $ad, 'matricula' => preg_replace('/\.0$/', '', $x($l, 'nu_matricula')), 'status' => mb_strtoupper($x($l, 'status_cliente_atual')) ?: 'SEM RECONQUISTA',
            'nao_elegivel' => isset($ix['flag_elegibilidade']) && $norm($x($l, 'flag_elegibilidade')) !== 'elegivel' ? 1 : 0,
            'status_anterior' => $x($l, 'status_cliente_anterior'), 'promessa_sem_retorno' => $norm($x($l, 'flag_promessa_sem_retorno')) === 'sim' ? 1 : 0,
            'consultor' => $nd($x($l, 'no_consultor')), 'supervisor' => $nd($x($l, 'no_supervisor')), 'coordenador_loja' => $nd($x($l, 'no_coordenador_loja')), 'gerente_loja' => $nd($x($l, 'no_gerente_loja')),
            'cashback' => $x($l, 'ic_cashback') === '1' ? 1 : 0, 'cashback_pct' => $num($x($l, 'pr_porcentagem_cashback')), 'cashback_parcela' => $num($x($l, 'vl_cashback_parcela')), 'cashback_primeira' => $num($x($l, 'vl_cashback_primeira_parcela')),
            'banco_origem' => $x($l, 'de_banco_origem'), 'banco_destino' => $x($l, 'de_banco_destino'), 'impedimento' => preg_replace('/[\x{0080}-\x{009F}]/u', '-', $x($l, 'de_motivo_impedido_operar')),
            'prioridade' => $x($l, 'flag_atuacao'), 'regra_pagamento' => $x($l, 'de_regra_pagamento'), 'link' => preg_match('#^https://#i', $x($l, 'link_reconquista')) ? $x($l, 'link_reconquista') : ''];
    }
    if (!$out) falha('Nenhuma adesão na planilha.');
    return $out;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && in_array($_POST['envio'] ?? '', ['reconquista', 'seguros'], true)) {
    try {
        if (!tabelas_existem()) falha('O sistema ainda não foi instalado.', 503);
        if (!esquema_atualizado()) atualizar_esquema();
        $chave = (string)($_POST['chave'] ?? '');
        $ehSg = ($_POST['envio'] ?? '') === 'seguros'; $abaChave = $ehSg ? 'Seguros' : 'Reconquista';   // cada robô tem a sua chave
        if (!preg_match('/^[a-f0-9]{64}$/', $chave)) falha("Chave de envio automático inválida. Gere a chave de novo na aba $abaChave.", 403);
        $s = db()->prepare('SELECT * FROM perfis WHERE ' . ($ehSg ? 'token_sg_auto' : 'token_rq_auto') . ' = ?'); $s->execute([hash('sha256', $chave)]); $me = $s->fetch();
        if (!$me || !(int)$me['ativo'] || nivel_n($me['nivel']) < nivel_n('superintendente')) falha("Chave de envio automático inválida ou de um usuário sem permissão. Gere a chave de novo na aba $abaChave.", 403);
        $f = $_FILES['arquivo'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) falha('A planilha não chegou ao servidor.');
        if ((int)$f['size'] > 25 * 1024 * 1024) falha('Planilha grande demais (máximo 25 MB).');
        $nome = basename((string)($f['name'] ?? 'base.xlsx'));
        $g = preg_match('/\.csv$/i', $nome) ? csv_linhas($f['tmp_name']) : xlsx_linhas($f['tmp_name']);
        if (($_POST['envio'] ?? '') === 'seguros') {   // robô: exportação do Extrator Produção Seguros (Painel FAM + MED)
            $diaF = sgp_bi_dia($g); $lsBi = sgp_bi_linhas($g);
            $r = $lsBi && count($lsBi[0]) > 5 ? sgp_gravar_mes_dias($lsBi, 'Automático · ' . $nome, (int)$me['id'], todos_perfis()) : ($diaF ? sgp_gravar_dia(sgp_bi_linhas($g), $diaF, 'Automático · ' . $nome, (int)$me['id'], todos_perfis()) : sgp_gravar_bi(sgp_bi_linhas($g), 'Automático · ' . $nome, (int)$me['id'], todos_perfis()));
            header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true, 'dados' => $r], JSON_UNESCAPED_UNICODE); exit;
        }
        $linhas = rq_bi_linhas($g);
        $perfisT = todos_perfis();
        for ($tent = 1; ; $tent++) {
            try { $r = rq_gravar_base_bi($linhas, texto('Automático · ' . $nome, 150), (int)$me['id'], $perfisT); break; }
            catch (PDOException $e) { if (db_em_transacao()) db()->rollBack(); if ($tent >= 3 || !preg_match('/deadlock|lock wait/i', $e->getMessage())) throw $e; usleep(800000 * $tent); }
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'dados' => $r + ['linhas' => count($linhas)]], JSON_UNESCAPED_UNICODE);
    } catch (ErroAgenda $e) {
        if (db_em_transacao()) db()->rollBack();
        http_response_code($e->status); header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        if (db_em_transacao()) db()->rollBack();
        error_log('Agenda de Negócios (envio automático da Reconquista): ' . $e->getMessage());
        http_response_code(500); header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'erro' => 'Erro no servidor: ' . mb_substr($e->getMessage(), 0, 300)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['favorito'] ?? '') === 'dna') {
    // documentos do Novo Consig (04/11/2026): o favorito conversa por fetch (resposta em JSON, liberada só para o Novo Consig)
    // 04/11/2026: o favorito "★ DNA Documentos" faz o mesmo dentro do Módulo de Vendas do DNA (dnabmg.help.com.br)
    $ncJson = in_array($_POST['tipo'] ?? '', ['nc', 'doc'], true) && isset($_POST['acao_nc']);
    if ($ncJson) { header('Access-Control-Allow-Origin: ' . (($_POST['tipo'] ?? '') === 'doc' ? 'https://dnabmg.help.com.br' : 'https://novoconsig.bancobmg.com.br')); header('Vary: Origin'); }
    try {
        if (!tabelas_existem()) falha('O sistema ainda não foi instalado.', 503);
        if (!esquema_atualizado()) atualizar_esquema();
        $chave = (string)($_POST['chave'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $chave)) falha('Chave do favorito inválida. Gere o favorito de novo na aba Dados.', 403);
        $colTok = coluna_favorito((string)($_POST['tipo'] ?? ''));
        $s = db()->prepare("SELECT * FROM perfis WHERE $colTok = ?");
        $s->execute([hash('sha256', $chave)]);
        $p = $s->fetch();
        if (!$p || !(int)$p['ativo'] || nivel_n($p['nivel']) < nivel_n('superintendente'))
            falha('Este favorito não vale mais (foi gerado um novo ou o acesso mudou). Gere o favorito de novo na aba Dados.', 403);
        if ($ncJson) {
            $ac = (string)$_POST['acao_nc']; $pdo = db();
            $ok = function ($d) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE); exit; };
            if ($ac === 'dna_faltam') {   // DNA: as propostas pagas do mês (Acumulado CNC, sem as do Novo Consig) ainda sem os documentos baixados
                $mes = (string)($_POST['mes'] ?? ''); if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');
                $r0 = $pdo->query('SELECT dados FROM parcial_acumulado ORDER BY id DESC LIMIT 1')->fetchColumn(); $d0 = $r0 ? json_decode($r0, true) : null;
                $d = $d0 && ($d0['mes'] ?? '') === $mes ? $d0 : extr_acum_base($mes); $ades = [];
                foreach (($d['linhas'] ?? []) as $l) if (($l[7] ?? '') !== NC_ORIGEM && preg_match('/^\d{5,20}$/', (string)($l[2] ?? ''))) $ades[(string)$l[2]] = 1;
                $ades = array_keys($ades); $tem = [];
                foreach (array_chunk($ades, 400) as $ch) { $q = $pdo->prepare('SELECT ade FROM nc_anexos_buscas WHERE ade IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $q->execute($ch); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $a) $tem[(string)$a] = 1; }
                $ok(['mes' => $mes, 'total' => count($ades), 'faltam' => array_values(array_filter($ades, function ($a) use ($tem) { return !isset($tem[$a]); }))]);
            }
            if ($ac === 'base_faltam') {   // Base DNA inteira (04/11/2026): as próximas propostas sem documentos, das mais novas para as mais antigas
                $lim = max(1, min(1000, (int)($_POST['limite'] ?? 200)));
                $q = $pdo->prepare('SELECT d.proposta FROM dna_base d WHERE NOT EXISTS (SELECT 1 FROM nc_anexos_buscas b WHERE b.ade = d.proposta) ORDER BY d.data_implantacao DESC, d.proposta DESC LIMIT ' . $lim); $q->execute();
                $tot = (int)$pdo->query('SELECT COUNT(*) FROM dna_base')->fetchColumn();
                $feitas = (int)$pdo->query('SELECT COUNT(*) FROM dna_base d WHERE EXISTS (SELECT 1 FROM nc_anexos_buscas b WHERE b.ade = d.proposta)')->fetchColumn();
                $ok(['total' => $tot, 'feitas' => $feitas, 'faltam' => array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN))]);
            }
            if ($ac === 'consig_salvar') { $v = json_decode((string)($_POST['consig'] ?? '[]'), true); $ok(['n' => is_array($v) ? nc_salvar_consig($v) : 0]); }   // favorito de documentos: guarda as pagas (sem mexer em mais nada)
            if ($ac === 'seguros_salvar') { $v = json_decode((string)($_POST['seguros'] ?? '[]'), true); $ok(['n' => is_array($v) ? nc_salvar_seguros($v) : 0]); }   // só guarda (a parcial de Seguros não muda)
            if ($ac === 'anexos_faltam') {   // quais propostas ainda não tiveram os documentos baixados
                $ades = array_values(array_unique(array_filter(array_map(function ($v) { return preg_replace('/\D/', '', (string)$v); }, (array)json_decode((string)($_POST['ades'] ?? '[]'), true)))));
                $tem = []; foreach (array_chunk($ades, 400) as $ch) { $q = $pdo->prepare('SELECT ade FROM nc_anexos_buscas WHERE ade IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $q->execute($ch); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $a) $tem[(string)$a] = 1; }
                $ok(['faltam' => array_values(array_filter($ades, function ($a) use ($tem) { return !isset($tem[$a]); }))]);
            }
            if ($ac === 'anexo') {   // um documento de uma proposta
                $ade = preg_replace('/\D/', '', (string)($_POST['ade'] ?? '')); $cod = (int)($_POST['codigo'] ?? 0);
                if ($ade === '' || strlen($ade) > 20 || $cod <= 0) falha('Documento sem proposta.');
                $f = $_FILES['arquivo'] ?? null;
                if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) falha('O documento não chegou.');
                if ((int)$f['size'] <= 0 || (int)$f['size'] > 15 * 1024 * 1024) falha('Documento vazio ou maior que 15 MB.');
                $mime = ind_mime($f['tmp_name']);
                if (!$mime) { $h = (string)@file_get_contents($f['tmp_name'], false, null, 0, 4); if (strncmp($h, "PK\x03\x04", 4) === 0) $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'; }
                if (!$mime) falha('Tipo de documento não aceito.');
                $sha = hash_file('sha256', $f['tmp_name']);
                $q = $pdo->prepare('SELECT id FROM nc_anexos WHERE ade = ? AND codigo = ?'); $q->execute([$ade, $cod]);
                if (!$q->fetchColumn()) {
                    $sub = 'nc/' . date('Y/m'); $pasta = ind_pasta() . '/' . $sub;
                    if (!is_dir($pasta) && !@mkdir($pasta, 0750, true)) falha('Não foi possível guardar o documento no servidor.', 500);
                    $nomeArq = bin2hex(random_bytes(20)) . '.bin';
                    if (!@move_uploaded_file($f['tmp_name'], $pasta . '/' . $nomeArq)) falha('Não foi possível guardar o documento no servidor.', 500);
                    $pdo->prepare('INSERT INTO nc_anexos (ade, codigo, descricao, nome, mime, tamanho, arquivo, sha256, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$ade, $cod, corta_txt(trim((string)($_POST['descricao'] ?? '')), 0, 150), corta_txt(preg_replace('/[\x00-\x1F\\\\\/:*?"<>|]+/u', '_', (string)($_POST['nome'] ?? '')), 0, 200), $mime, (int)$f['size'], $sub . '/' . $nomeArq, $sha, agora()]);
                }
                $ok(['ade' => $ade, 'codigo' => $cod]);
            }
            if ($ac === 'anexos_ok') {   // terminou de baixar os documentos da proposta
                $ade = preg_replace('/\D/', '', (string)($_POST['ade'] ?? '')); if ($ade === '' || strlen($ade) > 20) falha('Proposta inválida.');
                $pdo->prepare('DELETE FROM nc_anexos_buscas WHERE ade = ?')->execute([$ade]);
                $pdo->prepare('INSERT INTO nc_anexos_buscas (ade, n, em) VALUES (?, ?, ?)')->execute([$ade, (int)($_POST['n'] ?? 0), agora()]);
                $ok(['ade' => $ade]);
            }
            falha('Ação desconhecida.');
        }
        // Novo Consig (03/11/2026): Super Contas lidas dentro do portal pelo favorito "★ Novo Consig"
        if (($_POST['tipo'] ?? '') === 'nc') {
            $ps = json_decode((string)($_POST['propostas'] ?? ''), true); $us = json_decode((string)($_POST['usuarios'] ?? ''), true);
            if (!is_array($ps)) falha('O favorito não trouxe nada do Novo Consig.');
            if (count($ps) > 20000) falha('Envio grande demais.');
            $dt = function ($v) { $v = (string)$v; if (!preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}(:\d{2})?)/', $v, $m)) return null; $t = strtotime($v); return $t ? date('Y-m-d H:i:s', $t) : $m[1] . ' ' . $m[2]; };
            $pdo = db(); $agora = agora(); $n = 0; $pagas = 0;
            $up = $pdo->prepare(eh_mysql()
                ? 'INSERT INTO nc_propostas (ade, loja, nome_loja, digitador_cpf, digitado_em, cod_situacao, situacao, atividade, valor, valor_bruto, pago_em, status_em, atualizado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE loja=VALUES(loja), nome_loja=VALUES(nome_loja), digitador_cpf=COALESCE(VALUES(digitador_cpf), digitador_cpf), digitado_em=COALESCE(VALUES(digitado_em), digitado_em), cod_situacao=VALUES(cod_situacao), situacao=VALUES(situacao), atividade=VALUES(atividade), valor=VALUES(valor), valor_bruto=VALUES(valor_bruto), pago_em=COALESCE(VALUES(pago_em), pago_em), status_em=VALUES(status_em), atualizado_em=VALUES(atualizado_em)'
                : 'INSERT INTO nc_propostas (ade, loja, nome_loja, digitador_cpf, digitado_em, cod_situacao, situacao, atividade, valor, valor_bruto, pago_em, status_em, atualizado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT(ade) DO UPDATE SET loja=excluded.loja, nome_loja=excluded.nome_loja, digitador_cpf=COALESCE(excluded.digitador_cpf, digitador_cpf), digitado_em=COALESCE(excluded.digitado_em, digitado_em), cod_situacao=excluded.cod_situacao, situacao=excluded.situacao, atividade=excluded.atividade, valor=excluded.valor, valor_bruto=excluded.valor_bruto, pago_em=COALESCE(excluded.pago_em, pago_em), status_em=excluded.status_em, atualizado_em=excluded.atualizado_em');
            $pdo->beginTransaction();
            foreach ($ps as $p0) {
                if (!is_array($p0)) continue; $p0 = array_values($p0);
                $ade = preg_replace('/\D/', '', (string)($p0[0] ?? '')); if ($ade === '' || strlen($ade) > 20) continue;
                $cpfD = preg_replace('/\D/', '', (string)($p0[3] ?? '')); $cs = is_numeric($p0[5] ?? null) ? (int)$p0[5] : null;
                $pago = $cs === 2 ? $dt($p0[10] ?? '') : null;
                $up->execute([$ade, corta_txt((string)($p0[1] ?? ''), 0, 10), corta_txt((string)($p0[2] ?? ''), 0, 150), strlen($cpfD) === 11 ? $cpfD : null, $dt($p0[4] ?? ''), $cs,
                    corta_txt((string)($p0[6] ?? ''), 0, 40), corta_txt((string)($p0[7] ?? ''), 0, 150), is_numeric($p0[8] ?? null) ? round((float)$p0[8], 2) : null, is_numeric($p0[9] ?? null) ? round((float)$p0[9], 2) : null, $pago, $dt($p0[11] ?? ''), $agora]);
                $n++; if ($pago) $pagas++;
            }
            // nomes que o portal mostra (Usuários das lojas): só preenche quem ainda não tem nome cadastrado aqui
            $novosNomes = 0;
            if (is_array($us)) { $ins = $pdo->prepare(eh_mysql() ? 'INSERT IGNORE INTO nc_digitadores (cpf, nome, origem, atualizado_em) VALUES (?, ?, ?, ?)' : 'INSERT OR IGNORE INTO nc_digitadores (cpf, nome, origem, atualizado_em) VALUES (?, ?, ?, ?)');
                foreach ($us as $cpf => $nome) { $cpf = preg_replace('/\D/', '', (string)$cpf); $nome = texto($nome, 150); if (strlen($cpf) !== 11 || !$nome) continue; $ins->execute([$cpf, mb_strtoupper($nome), 'portal', $agora]); $novosNomes += $ins->rowCount(); } }
            // Consignado INSS / Privado pagos
            $cs0 = json_decode((string)($_POST['consig'] ?? ''), true); $nCons = is_array($cs0) ? nc_salvar_consig($cs0) : 0;
            // seguros do mês (aba Seguro do Novo Consig): guarda cada proposta; a parcial de Seguros é montada depois do commit
            $sg0 = json_decode((string)($_POST['seguros'] ?? ''), true); $sgMes = (string)($_POST['mes'] ?? ''); $nSg = is_array($sg0) && preg_match('/^\d{4}-\d{2}$/', $sgMes) ? nc_salvar_seguros($sg0) : 0;
            // alertas ativos das propostas (só quando o favorito novo mandou a lista de propostas que conferiu)
            $al0 = json_decode((string)($_POST['alertas'] ?? ''), true); $vis0 = json_decode((string)($_POST['vistas'] ?? ''), true); $nAl = 0; $novosAl = 0;
            if (is_array($al0) && is_array($vis0)) {
                $ativos = [];
                $selA = $pdo->prepare('SELECT id, ativo FROM nc_alertas WHERE chave = ?');
                $insA = $pdo->prepare('INSERT INTO nc_alertas (ade, chave, titulo, instrucao, prazo, servico, loja, nome_loja, digitador_cpf, criado_em, visto_em, ativo) VALUES (?,?,?,?,?,?,?,?,?,?,?,1)');
                $updA = $pdo->prepare('UPDATE nc_alertas SET titulo = ?, instrucao = ?, prazo = ?, servico = ?, loja = ?, nome_loja = ?, digitador_cpf = COALESCE(?, digitador_cpf), ativo = 1, resolvido_em = NULL WHERE id = ?');
                foreach (array_slice($al0, 0, 5000) as $a0) {
                    if (!is_array($a0)) continue; $a0 = array_values($a0);
                    $ade = preg_replace('/\D/', '', (string)($a0[0] ?? '')); if ($ade === '' || strlen($ade) > 20 || !is_array($a0[5] ?? null)) continue;
                    $cpfD = preg_replace('/\D/', '', (string)($a0[4] ?? '')); $cpfD = strlen($cpfD) === 11 ? $cpfD : null;
                    foreach ($a0[5] as $x) {
                        if (!is_array($x)) continue; $x = array_values($x);
                        $tit = corta_txt(trim((string)($x[1] ?? '')), 0, 200); if ($tit === '') continue;
                        $ins = corta_txt(trim((string)($x[2] ?? '')), 0, 1000);
                        $chave = $ade . '|' . md5($tit);
                        $prazo = preg_match('/\[(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}):(\d{2})/', $ins, $m) ? "$m[3]-$m[2]-$m[1] $m[4]:$m[5]:00" : null;
                        $selA->execute([$chave]); $ex = $selA->fetch();
                        $vals = [$tit, $ins, $prazo, corta_txt((string)($a0[1] ?? ''), 0, 80), corta_txt((string)($a0[2] ?? ''), 0, 10), corta_txt((string)($a0[3] ?? ''), 0, 150)];
                        if ($ex) { $updA->execute(array_merge($vals, [$cpfD, (int)$ex['id']])); $ativos[(int)$ex['id']] = 1; }
                        else { $insA->execute([$ade, $chave, $vals[0], $vals[1], $vals[2], $vals[3], $vals[4], $vals[5], $cpfD, $dt($x[3] ?? ''), $agora]); $ativos[(int)$pdo->lastInsertId()] = 1; $novosAl++; }
                        $nAl++;
                    }
                }
                // o alerta que sumiu de uma proposta conferida agora foi resolvido
                $vis = []; foreach ($vis0 as $v) { $v = preg_replace('/\D/', '', (string)$v); if ($v !== '') $vis[$v] = 1; }
                $fim = $pdo->prepare('UPDATE nc_alertas SET ativo = 0, resolvido_em = ? WHERE id = ?');
                foreach ($pdo->query('SELECT id, ade FROM nc_alertas WHERE ativo = 1')->fetchAll() as $r) if (!isset($ativos[(int)$r['id']]) && isset($vis[(string)$r['ade']])) $fim->execute([$agora, (int)$r['id']]);
            }
            $pdo->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['nc_ultimo']);
            $pdo->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['nc_ultimo', json_encode(['em' => $agora, 'por' => $p['nome'], 'n' => $n, 'dias' => (int)($_POST['dias'] ?? 0), 'mes' => preg_match('/^\d{4}-\d{2}$/', (string)($_POST['mes'] ?? '')) ? (string)$_POST['mes'] : null], JSON_UNESCAPED_UNICODE)]);
            $pdo->commit();
            $sgRes = null;
            if (is_array($sg0) && preg_match('/^\d{4}-\d{2}$/', $sgMes) && $sgMes <= date('Y-m')) {
                try { $sgRes = nc_seguros_parcial($sgMes, (int)$p['id']); } catch (ErroAgenda $e) { $sgRes = ['erro' => $e->getMessage()]; } catch (Throwable $e) { error_log('Joy 360 (seguros Novo Consig): ' . $e->getMessage()); $sgRes = ['erro' => 'não consegui montar a parcial de Seguros.']; }
            }
            $semNome = (int)$pdo->query("SELECT COUNT(DISTINCT p.digitador_cpf) FROM nc_propostas p LEFT JOIN nc_digitadores d ON d.cpf = p.digitador_cpf WHERE p.digitador_cpf IS NOT NULL AND d.cpf IS NULL")->fetchColumn();
            $modo = (string)($_POST['modo'] ?? 'tudo');
            $modoNome = ['sc' => 'Super Conta', 'inss' => 'Consignado INSS', 'privado' => 'Consignado Privado', 'seg' => 'Seguros'][$modo] ?? null;
            pagina_favorito(true, 'Novo Consig atualizado' . ($modoNome ? ' · ' . $modoNome : ''), trim((in_array($modo, ['tudo', 'sc'], true) ? $n . ' Super Contas do Novo Consig (' . $pagas . ' pagas) foram para o Joy 360: entram no Acumulado CNC, no Número mágico e nas Digitadas do dia.' : '')
                . (is_array($cs0) && in_array($modo, ['tudo', 'inss', 'privado'], true) ? ' ' . ($modoNome ?: 'Consignado INSS e Privado') . ': ' . $nCons . ' propostas pagas.' : ''))
                . ($sgRes ? (isset($sgRes['erro']) ? ' Seguros: ' . $sgRes['erro'] : ' Seguros de ' . substr($sgMes, 5, 2) . '/' . substr($sgMes, 0, 4) . ': ' . (int)$sgRes['digitado'] . ' digitados e ' . (int)$sgRes['aprovado'] . ' formalizados (FAM + MED)' . ($sgMes < date('Y-m') ? ', gravados como fechamento do mês.' : '; a parcial de Seguros foi atualizada.')) : '')
                . (is_array($al0) && is_array($vis0) ? ' Alertas ativos: ' . $nAl . ($novosAl ? ' (' . $novosAl . ' novos, já avisados no sino)' : '') . '.' : '') . ($semNome ? ' Há ' . $semNome . ' CPF(s) de digitador sem nome: cadastre em Dados › Acumulado CNC › Digitadores do Novo Consig.' : ''));
        }
        // Base DNA: uma janela de até 30 dias de propostas digitadas por vez
        if (($_POST['tipo'] ?? '') === 'base') {
            $de = (string)($_POST['de'] ?? ''); $ate = (string)($_POST['ate'] ?? '');
            if (!data_valida($de) || !data_valida($ate) || $de > $ate) falha('Período inválido vindo do DNA.');
            @set_time_limit(120);
            $ls = dna_ler_base((string)($_POST['base'] ?? ''));
            if ($ls) base_dna_gravar($ls, $de, $ate, 'Favorito Base DNA', (int)$p['id']);
            $fmt = function ($d) { return substr($d, 8, 2) . '/' . substr($d, 5, 2) . '/' . substr($d, 0, 4); };
            pagina_favorito(true, 'Base DNA atualizada', $fmt($de) . ' a ' . $fmt($ate) . ': ' . count($ls) . ' propostas.');
        }
        $partes = json_decode((string)($_POST['partes'] ?? ''), true);
        $partes = is_array($partes) ? $partes : [];
        $digCsv = (string)($_POST['digitadas'] ?? '');
        $erros = corta_txt(trim((string)($_POST['erros'] ?? '')), 0, 300);
        if ((!$partes && $digCsv === '') || count($partes) > 4) falha('O favorito não trouxe nada do DNA.' . ($erros !== '' ? ' ' . $erros : ''));
        $msgs = [];
        // acompanhamento de propostas: as digitadas dos últimos 30 dias, com o status de agora
        $estCsv = (string)($_POST['esteira'] ?? '');
        if ($estCsv !== '') { try { esteira_atualizar(dna_ler_digitadas($estCsv)['linhas']); } catch (Throwable $e) { /* não impede o resto */ } }
        // Digitadas do dia
        if ($digCsv !== '') {
            $digSt = (string)($_POST['digitadas_status'] ?? '');
            $diaEsc = (string)($_POST['dia'] ?? '');
            if ($diaEsc !== '' && (!data_valida($diaEsc) || $diaEsc > date('Y-m-d'))) falha('Dia da extração inválido.');
            $d = digitadas_juntar([dna_ler_digitadas($digCsv), $digSt !== '' ? dna_ler_digitadas($digSt) : null], $diaEsc !== '' ? $diaEsc : null);
            if ($d['linhas']) {
                parcial_gravar('parcial_digitadas', parcial_digitadas_valida($d), 'Favorito DNA', (int)$p['id']);
                $msgs[] = 'Digitadas do dia (' . substr($d['dia'], 8, 2) . '/' . substr($d['dia'], 5, 2) . '): ' . count($d['linhas']) . ' propostas no relatório'
                    . ($digSt !== '' ? ' (extração por Proposta e por Status).' : '; a extração por Status não veio, então faltam as digitadas em outro dia que viraram Paga/Aprovada no dia.');
            } else $msgs[] = 'Digitadas do dia: o DNA não devolveu propostas.';
        }
        if (!$partes) pagina_favorito(true, 'Digitadas do dia atualizadas', implode(' ', $msgs) . ($erros !== '' ? ' O Acumulado CNC não foi atualizado: ' . $erros : ''));
        $novas = []; $de = null; $ate = null;
        foreach ($partes as $pt) {
            $d1 = (string)($pt['de'] ?? ''); $d2 = (string)($pt['ate'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d1) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d2) || $d1 > $d2) falha('Período inválido vindo do DNA.');
            $novas = array_merge($novas, dna_ler_csv((string)($pt['csv'] ?? '')));
            $de = $de === null || $d1 < $de ? $d1 : $de; $ate = $ate === null || $d2 > $ate ? $d2 : $ate;
        }
        if (substr($de, 0, 7) !== substr($ate, 0, 7)) falha('Período inválido vindo do DNA.');
        $res = acumulado_mesclar(extr_acum_base(substr($ate, 0, 7)), $novas, $de, $ate, 'Favorito DNA');
        if (!$res['linhas']) falha('O DNA não devolveu nenhuma proposta paga neste mês.', 404);
        $onde = extr_gravar_acumulado(parcial_acumulado_valida($res), 'Favorito DNA', (int)$p['id']);
        if ($onde === 'fechado') $msgs[] = 'O mês ' . substr($ate, 5, 2) . '/' . substr($ate, 0, 4) . ' já estava fechado: a produção foi para ele (veja em Dados › Mês da extração); o mês atual não mudou.';
        $total = round(array_sum(array_column($res['linhas'], 8)), 2);
        $fmt = function ($d) { return substr($d, 8, 2) . '/' . substr($d, 5, 2); };
        pagina_favorito(true, $digCsv !== '' ? 'Acumulado CNC e Digitadas do dia atualizados' : 'Acumulado CNC atualizado',
            'Acumulado CNC: ' . count($novas) . ' propostas pagas de ' . $fmt($de) . ' a ' . $fmt($ate) . ' vieram do DNA; acumulado do mês: '
            . count($res['linhas']) . ' propostas · R$ ' . number_format($total, 2, ',', '.') . '. ' . implode(' ', $msgs) . ($erros !== '' ? ' Aviso: ' . $erros : ''));
    } catch (ErroAgenda $e) {
        if ($ncJson) { http_response_code(200); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE); exit; }
        pagina_favorito(false, 'Não foi possível enviar', $e->getMessage());
    } catch (Throwable $e) {
        error_log('Agenda de Negócios (favorito DNA): ' . $e->getMessage());
        if (!empty($ncJson)) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'erro' => 'Erro no servidor.'], JSON_UNESCAPED_UNICODE); exit; }
        pagina_favorito(false, 'Não foi possível enviar', 'Erro no servidor. Tente de novo; se continuar, avise o administrador.');
    }
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_AGENDA'] ?? '') !== '1') falha('Pedido inválido.', 405);
    // envio de documento (Indicação): vem como formulário com arquivo; o resto, como JSON
    $req = stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0 ? $_POST : json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($req) || !isset($req['acao'])) falha('Pedido inválido.');
    $acao = (string)$req['acao'];

    if (!tabelas_existem()) falha('O sistema ainda não foi instalado. Abra instalar.php no navegador.', 503);
    // atualização automática: cria tabelas novas de versões mais recentes
    if (!esquema_atualizado()) atualizar_esquema();

    /* --------- ações sem login --------- */
    if ($acao === 'entrar') {
        $email = strtolower(trim((string)($req['email'] ?? '')));
        $senha = (string)($req['senha'] ?? '');
        if ($email === '' || $senha === '') falha('Informe e-mail e senha.');
        $limite = date('Y-m-d H:i:s', time() - MINUTOS_BLOQUEIO * 60);
        $s = db()->prepare('SELECT COUNT(*) FROM tentativas WHERE email = ? AND em >= ?');
        $s->execute([$email, $limite]);
        if ((int)$s->fetchColumn() >= MAX_TENTATIVAS) falha('Muitas tentativas erradas. Aguarde ' . MINUTOS_BLOQUEIO . ' minutos e tente de novo.', 429);
        $s = db()->prepare('SELECT * FROM perfis WHERE email = ?');
        $s->execute([$email]);
        $p = $s->fetch();
        $hash = $p ? $p['senha_hash'] : '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        if (!password_verify($senha, $hash) || !$p) {
            db()->prepare('INSERT INTO tentativas (email, em) VALUES (?, ?)')->execute([$email, agora()]);
            falha('E-mail ou senha incorretos.');
        }
        db()->prepare('DELETE FROM tentativas WHERE email = ? OR em < ?')->execute([$email, date('Y-m-d H:i:s', time() - 86400)]);
        if (password_needs_rehash($p['senha_hash'], PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE perfis SET senha_hash = ? WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $p['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$p['id'];
        $_SESSION['visto'] = time();
        enviar(perfil_publico($p));
    }
    if ($acao === 'sair') {
        $_SESSION = [];
        session_destroy();
        enviar(null);
    }

    /* --------- daqui em diante precisa estar logado --------- */
    $me = null;
    if (!empty($_SESSION['uid'])) {
        $limite = (int)($CONFIG['minutos_sessao'] ?? 240) * 60;
        if (time() - (int)($_SESSION['visto'] ?? 0) > $limite) { $_SESSION = []; session_destroy(); }
        else { $me = buscar_perfil($_SESSION['uid']); $_SESSION['visto'] = time(); }
    }
    if ($acao === 'sessao') enviar($me ? perfil_publico($me) : null);
    if (!$me) falha('Sua sessão expirou. Entre de novo.', 401);

    if ($acao === 'trocarSenha') {
        $nova = (string)($req['nova'] ?? '');
        if (strlen($nova) < 8) falha('A senha precisa ter pelo menos 8 caracteres.');
        if (!(int)$me['trocar_senha']) {
            $s = db()->prepare('SELECT senha_hash FROM perfis WHERE id = ?');
            $s->execute([$me['id']]);
            if (!password_verify((string)($req['atual'] ?? ''), (string)$s->fetchColumn())) falha('A senha atual está incorreta.');
        }
        db()->prepare('UPDATE perfis SET senha_hash = ?, trocar_senha = 0 WHERE id = ?')->execute([password_hash($nova, PASSWORD_DEFAULT), $me['id']]);
        enviar(perfil_publico(buscar_perfil($me['id'])));
    }
    if (!(int)$me['ativo']) falha('Seu acesso está bloqueado. Fale com o administrador.', 403);
    if ((int)$me['trocar_senha']) falha('Crie uma senha nova antes de continuar.', 403);

    $perfis = todos_perfis();
    $equipe = equipe_ids($me, $perfis);
    $na_equipe = function ($id) use ($equipe) { return $id !== null && in_array((int)$id, $equipe, true); };
    $master = $me['nivel'] === 'master';
    // Regional e Superintendente também gerenciam usuários, só dentro da própria equipe e abaixo do próprio nível
    $gestor = nivel_n($me['nivel']) >= nivel_n('regional') && $me['nivel'] !== 'qualidade';   // a coordenadora da qualidade não cadastra usuários
    $abaixo_de_mim = function ($nivel) use ($me, $master) { return $master || nivel_n($nivel) < nivel_n($me['nivel']); };
    $loja_permitida = function ($loja) use ($me, $master, $na_equipe) {
        if ($master || $loja === null) return true;
        $s = db()->prepare('SELECT regional_id FROM lojas WHERE id = ?');
        $s->execute([(int)$loja]);
        $r = $s->fetchColumn();
        if ($me['nivel'] === 'regional') return $r !== null && $r !== false && (int)$r === (int)$me['id'];
        return $r === null || $r === false || $na_equipe($r);
    };
    $uid = (int)$me['id'];

    // coordenadora da qualidade: na Reconquista só olha (não registra contato, não insere, não transfere, não apaga)
    if ($me['nivel'] === 'qualidade' && in_array($acao, ['salvarReconquistaBase', 'apagarUltimaBaseReconquista', 'reconquistaAtribuir', 'salvarReconquistaContato', 'salvarReconquistaManual', 'salvarRqPromessas', 'salvarRqMetas', 'associarReconquistaManualLoja', 'excluirReconquistaManual', 'excluirReconquistaContato'], true))
        falha('A Coordenadora da Qualidade tem só a visão da Reconquista.', 403);
    if ($me['nivel'] === 'qualidade' && in_array($acao, ['salvarSeguro', 'salvarSegurosPlanilha', 'validarSeguros', 'excluirSeguro'], true))
        falha('A Coordenadora da Qualidade tem só a visão dos Seguros.', 403);
    // Financeiro (29/10/2026): só a aba Financeiro (e o básico do site); não vê agenda, clientes, parciais nem Calculadora
    if ($me['nivel'] === 'financeiro' && !in_array($acao, FIN_ACOES, true))
        falha('O cargo Financeiro só tem acesso à aba Financeiro.', 403);
    switch ($acao) {
        case 'versao':
            // checagem leve (a cada 10 s nas telas abertas): só um resumo do que mudou, dentro da equipe de quem pergunta
            $ph = implode(',', array_fill(0, count($equipe), '?'));
            $q = function ($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); $r = $s->fetch(PDO::FETCH_NUM); return $r ? implode('|', array_map('strval', $r)) : ''; };
            enviar([
                'ac' => $q("SELECT COUNT(*), MAX(id), MAX(atualizado_em) FROM acionamentos WHERE consultor_id IN ($ph)", $equipe),
                'op' => $q("SELECT COUNT(*), MAX(id), COUNT(valor) FROM oportunidades WHERE consultor_id IN ($ph)", $equipe),
                'tf' => in_array($me['nivel'], ['coordenador', 'qualidade'], true) ? '' : $q("SELECT COUNT(*), MAX(id) FROM transferencias WHERE de_id IN ($ph) OR para_id IN ($ph)", array_merge($equipe, $equipe)),
                'rf' => $q("SELECT COUNT(*), MAX(atualizado_em) FROM refins WHERE consultor_id IN ($ph)", $equipe),
                'us' => md5(json_encode(array_map(function ($p) { return [$p['id'], $p['nome'], $p['nivel'], $p['superior_id'], $p['loja_id'], $p['codigo'], $p['ativo']]; }, $perfis)))
                    . $q('SELECT COUNT(*), SUM(COALESCE(regional_id, 0)), MAX(id) FROM lojas'),
                'mix' => $q('SELECT MAX(id) FROM parcial_mix'),
                'desafio' => $q('SELECT MAX(id) FROM parcial_desafio'),
                'cnc' => $q('SELECT MAX(id) FROM parcial_cnc'),
                'magico' => $q('SELECT MAX(id) FROM parcial_magico'),
                'sg' => seguros_pode($me) ? $q("SELECT COUNT(*), MAX(id), MAX(validado_em), SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) FROM seguros") . '|' . $q('SELECT MAX(id) FROM parcial_seguros') : '',
                'baldes' => $q('SELECT MAX(id) FROM parcial_baldes') . '|' . $q('SELECT COUNT(*), SUM(COALESCE(regional_id, 0)) FROM lojas'),
                'acumulado' => nivel_n($me['nivel']) >= nivel_n('superintendente') ? $q('SELECT MAX(id) FROM parcial_acumulado') : '',
                'digitadas' => nivel_n($me['nivel']) >= nivel_n('superintendente') ? $q('SELECT MAX(id) FROM parcial_digitadas') : '',
                'nm' => nivel_n($me['nivel']) >= nivel_n('superintendente') ? $q('SELECT MAX(id) FROM parcial_nm') : '',
                'rq' => $me['nivel'] !== 'coordenador' && nivel_n($me['nivel']) >= nivel_n(RQ_NIVEL_MINIMO) ? $q('SELECT MAX(id) FROM reconquista_envios') . '|' . $q('SELECT COUNT(*), MAX(id) FROM reconquista_contatos') . '|' . $q('SELECT MAX(id) FROM dna_base_envios') . '|' . $q('SELECT COUNT(responsavel_id), MAX(atribuido_em) FROM reconquista') . '|' . $q('SELECT COUNT(*), MAX(id) FROM reconquista_manuais') . '|' . md5((string)$q("SELECT valor FROM sistema WHERE chave = 'rq_metas'") . (string)$q("SELECT valor FROM sistema WHERE chave = 'rq_promessas'")) : '',
                'bd' => nivel_n($me['nivel']) >= nivel_n('superintendente') ? $q('SELECT MAX(id) FROM dna_base_envios') : '',
                // sino de notificações: quando cada parcial foi atualizada e o que esta pessoa já viu
                'notif' => notificacoes_parciais(),
                'lidas' => notif_lidas($uid),
                // alertas do Novo Consig (04/11/2026): muda quando chega, resolve ou alguém marca como visto
                'nca' => (function () use ($q, $uid) { try { return $q('SELECT COUNT(*), MAX(id), SUM(ativo) FROM nc_alertas') . '|' . $q('SELECT COUNT(*) FROM nc_alertas_lidos WHERE perfil_id = ?', [$uid]); } catch (Throwable $e) { return ''; } })(),
            ]);

        case 'notifLidas':
            // marca como lidas as notificações das parciais informadas (ou todas)
            $tipos = is_array($req['tipos'] ?? null) ? $req['tipos'] : array_keys(PARCIAIS_NOTIF);
            $lidas = notif_lidas($uid);
            $atual = notificacoes_parciais();
            foreach ($tipos as $t) if (isset(PARCIAIS_NOTIF[$t]) && $atual[$t]) $lidas[$t] = $atual[$t];
            db()->prepare('UPDATE perfis SET notif_lidas = ? WHERE id = ?')->execute([json_encode($lidas), $uid]);
            enviar($lidas);

        case 'perfis':
            enviar(array_values(array_map('perfil_publico', array_filter($perfis, function ($p) use ($na_equipe, $uid) {
                return (int)$p['id'] === $uid || $na_equipe($p['id']);
            }))));

        case 'diasUteis':
            // calendário de dias úteis (03/11/2026): por mês, os dias de segunda a sexta que NÃO são úteis (feriados nacionais, estaduais e municipais)
            $v = json_decode((string)db()->query("SELECT valor FROM sistema WHERE chave = 'dias_uteis'")->fetchColumn(), true);
            enviar(is_array($v) ? $v : new stdClass());

        case 'salvarDiasUteis':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master definem os dias úteis.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês inválido.');
            $fora = [];
            foreach ((is_array($req['fora'] ?? null) ? $req['fora'] : []) as $d) { $d = (string)$d; if (data_valida($d) && substr($d, 0, 7) === $mes) $fora[$d] = true; }
            $fora = array_keys($fora); sort($fora);
            $pdo = db();
            $v = json_decode((string)$pdo->query("SELECT valor FROM sistema WHERE chave = 'dias_uteis'")->fetchColumn(), true); if (!is_array($v)) $v = [];
            // feriados só de algumas lojas (estaduais / municipais): {dia: [ids das lojas]}
            $lojasOk = array_map('strval', db()->query('SELECT id FROM lojas')->fetchAll(PDO::FETCH_COLUMN)); $locais = [];
            foreach ((is_array($req['locais'] ?? null) ? $req['locais'] : []) as $d => $ids) { $d = (string)$d;
                if (!data_valida($d) || substr($d, 0, 7) !== $mes || in_array($d, $fora, true) || !is_array($ids)) continue;
                $ids = array_values(array_unique(array_filter(array_map(function ($i) { return is_numeric($i) ? (int)$i : (string)$i; }, $ids), function ($i) use ($lojasOk) { return in_array((string)$i, $lojasOk, true); })));
                if ($ids) $locais[$d] = $ids; }
            ksort($locais);
            $todosDias = array_merge($fora, array_keys($locais));
            $v[$mes] = ['fora' => $fora, 'locais' => (object)$locais, 'nomes' => array_slice(array_map(function ($x) { return texto($x, 40); }, array_intersect_key(is_array($req['nomes'] ?? null) ? $req['nomes'] : [], array_flip($todosDias))), 0, 31, true), 'por' => $me['nome'], 'em' => str_replace(' ', 'T', agora())];
            ksort($v);
            $pdo->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['dias_uteis']);
            $pdo->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['dias_uteis', json_encode($v, JSON_UNESCAPED_UNICODE)]);
            enviar($v);

        case 'mediaEmpresa':
            // só números agregados da empresa toda (sem dados de clientes nem de pessoas), para comparar no Relatório
            if (nivel_n($me['nivel']) < nivel_n('supervisor')) falha('Sem permissão.', 403);
            $f = is_array($req['filtros'] ?? null) ? $req['filtros'] : [];
            $w = []; $pw = [];
            if (!empty($f['feitoDe'])) { if (!data_valida($f['feitoDe'])) falha('Data inválida.'); $w[] = 'a.data_contato >= ?'; $pw[] = $f['feitoDe']; }
            if (!empty($f['feitoAte'])) { if (!data_valida($f['feitoAte'])) falha('Data inválida.'); $w[] = 'a.data_contato <= ?'; $pw[] = $f['feitoAte']; }
            $cond = $w ? ' AND ' . implode(' AND ', $w) : '';
            $s = db()->prepare("SELECT COUNT(*) FROM (" . SQL_FASE . " WHERE 1 = 1" . $cond . ") a JOIN perfis p ON p.id = a.consultor_id WHERE p.nivel IN ('consultor', 'estagiario', 'supervisor') AND a.resultado <> 'nao_atendeu' AND a.fase_importada IS NULL AND a.fase = 1");   // só contatos de Fase 1   // contatos de feras, estagiários e supervisores ("Não atendeu" e inserção manual não contam); o divisor é só o nº de feras
            $s->execute($pw);
            $total = (int)$s->fetchColumn();
            $s = db()->prepare("SELECT COUNT(*) FROM perfis p WHERE p.nivel = 'consultor' AND (p.ativo = 1 OR EXISTS (SELECT 1 FROM acionamentos a WHERE a.consultor_id = p.id" . $cond . '))');
            $s->execute($pw);
            enviar(['total' => $total, 'consultores' => (int)$s->fetchColumn()]);

        case 'acionamentos':
            $f = is_array($req['filtros'] ?? null) ? $req['filtros'] : [];
            $prev = !empty($f['proxDe']) || !empty($f['proxAte']);
            $extra = $prev ? ['a.proximo_contato IS NOT NULL'] : [];
            $pe = [];
            if (!empty($f['resultado'])) {
                if (!in_array($f['resultado'], RESULTADOS, true)) falha('Resultado inválido no filtro.');
                $extra[] = 'a.resultado = ?'; $pe[] = $f['resultado'];
            }
            if (!empty($f['consultor'])) {
                if (!$na_equipe($f['consultor'])) enviar([]);
                $extra[] = 'a.consultor_id = ?'; $pe[] = (int)$f['consultor'];
            }
            enviar(consultar_acionamentos($equipe, $f, $prev, implode(' AND ', $extra), $pe));

        case 'fechadosDna':
            // contratos pagos no DNA (que a fera ainda não registrou): os da equipe e, para supervisor para cima, os "a atribuir" das lojas dele
            $pdo = db();
            $sy = json_decode((string)$pdo->query("SELECT valor FROM sistema WHERE chave = 'fdna_sync'")->fetchColumn(), true);
            if (!$sy || strtotime($sy['em']) < time() - 600) { try { fdna_sincronizar(); } catch (Throwable $e) { } }   // no máximo a cada 10 minutos (e a cada Base DNA enviada)
            $f = is_array($req['filtros'] ?? null) ? $req['filtros'] : [];
            $w = ['acionamento_id IS NULL']; $par = [];
            if (data_valida((string)($f['feitoDe'] ?? ''))) { $w[] = 'data >= ?'; $par[] = $f['feitoDe']; }
            if (data_valida((string)($f['feitoAte'] ?? ''))) { $w[] = 'data <= ?'; $par[] = $f['feitoAte']; }
            $s = $pdo->prepare('SELECT proposta, cpf, cliente, produto, valor, data, loja_id, loja_dna, usuario_dna, consultor_id, origem, atribuido_por FROM fechados_dna WHERE ' . implode(' AND ', $w) . ' ORDER BY data DESC, proposta DESC'); $s->execute($par);
            $lojasAtr = fdna_lojas($me, $perfis); $podeAtr = nivel_n($me['nivel']) >= nivel_n('supervisor') && $me['nivel'] !== 'qualidade' && $me['nivel'] !== 'fera_consig';
            $out = [];
            foreach ($s->fetchAll() as $r) {
                $cid = $r['consultor_id'] !== null ? (int)$r['consultor_id'] : null; $lj = $r['loja_id'] !== null ? (int)$r['loja_id'] : null;
                $vis = $cid !== null ? $na_equipe($cid) : ($lojasAtr === null || ($lj !== null && in_array($lj, $lojasAtr, true)));
                if (!$vis || ($cid === null && !$podeAtr && $lojasAtr !== null)) continue;
                // compacto (uma lista por contrato, sem nomes de campo): o histórico inteiro da empresa cabe numa resposta leve
                $out[] = [$r['proposta'], $r['cpf'], $r['cliente'], $r['produto'], $r['valor'] === null ? null : (float)$r['valor'], $r['data'], $lj === null ? null : (string)$lj, $r['loja_dna'], $r['usuario_dna'],
                    $cid === null ? null : (string)$cid, $r['origem'] === 'manual' ? 1 : 0, $r['atribuido_por'] ? (int)$r['atribuido_por'] : null];
            }
            enviar(['itens' => $out, 'pode_atribuir' => $podeAtr, 'sync' => $sy ? $sy['em'] : null]);

        case 'atribuirFechadoDna':
            // o supervisor (ou acima) escolhe a fera de um contrato pago no DNA; fica fixo (não muda mais sozinho)
            if (nivel_n($me['nivel']) < nivel_n('supervisor') || in_array($me['nivel'], ['qualidade', 'fera_consig'], true)) falha('Só o supervisor (ou acima) atribui a fera.', 403);
            $prop = (string)($req['proposta'] ?? ''); $cid = (int)($req['consultor_id'] ?? 0);
            $s = db()->prepare('SELECT * FROM fechados_dna WHERE proposta = ?'); $s->execute([$prop]); $r = $s->fetch();
            if (!$r) falha('Contrato não encontrado.', 404);
            $lojasAtr = fdna_lojas($me, $perfis);
            $okAntes = $r['consultor_id'] !== null ? $na_equipe($r['consultor_id']) : ($lojasAtr === null || ($r['loja_id'] !== null && in_array((int)$r['loja_id'], $lojasAtr, true)));
            if (!$master && !$okAntes) falha('Este contrato não é da sua equipe.', 403);
            if (!$cid || (!$master && !$na_equipe($cid))) falha('Escolha uma pessoa da sua equipe.');
            db()->prepare("UPDATE fechados_dna SET consultor_id = ?, loja_id = ?, origem = 'manual', atribuido_por = ?, atribuido_em = ?, atualizado_em = ? WHERE proposta = ?")->execute([$cid, loja_de($cid, $perfis), $uid, agora(), agora(), $prop]);
            enviar(['ok' => true]);

        case 'retornos':
            enviar(consultar_acionamentos($equipe, [], true, "a.proximo_contato IS NOT NULL AND a.resultado <> 'fechou' AND a.perdido IS NULL", [], 't.proximo_contato ASC, t.id ASC'));

        case 'porCpf':
            $cpf = preg_replace('/\D/', '', (string)($req['cpf'] ?? ''));
            enviar(consultar_acionamentos($equipe, [], false, 'a.cpf = ?', [$cpf]));

        case 'historico':
            $id = (int)($req['id'] ?? 0);
            $a = buscar_acionamento($id);
            if (!$master && (!$a || !$na_equipe($a['consultor_id']))) enviar([]);
            $s = db()->prepare('SELECT * FROM historico WHERE acionamento_id = ? ORDER BY em, id');
            $s->execute([$id]);
            enviar(array_map(function ($h) {
                return ['id' => (int)$h['id'], 'acionamento_id' => (int)$h['acionamento_id'], 'acao' => $h['acao'],
                    'dados_antigos' => $h['dados_antigos'] ? json_decode($h['dados_antigos'], true) : null,
                    'dados_novos' => $h['dados_novos'] ? json_decode($h['dados_novos'], true) : null,
                    'usuario_id' => $h['usuario_id'] === null ? null : (string)$h['usuario_id'],
                    'em' => str_replace(' ', 'T', (string)$h['em'])];
            }, $s->fetchAll()));

        case 'salvarAcionamento':
            $d = is_array($req['dados'] ?? null) ? $req['dados'] : [];
            $id = isset($req['id']) && $req['id'] ? (int)$req['id'] : null;
            $cpf = preg_replace('/\D/', '', (string)($d['cpf'] ?? ''));
            if (!cpf_valido($cpf)) falha('CPF inválido. Confira os dígitos.');
            $resultado = (string)($d['resultado'] ?? '');
            if (!in_array($resultado, RESULTADOS, true)) falha('Escolha o resultado do contato.');
            $canal = (string)($d['canal'] ?? '');
            if (!in_array($canal, CANAIS, true)) falha('Informe se o contato foi por WhatsApp, Ligação, Help Liga! ou Presencial.');
            $data = (string)($d['data_contato'] ?? '');
            if (!data_valida($data) || $data > date('Y-m-d')) falha('A data do contato não pode ser no futuro.');
            $prox = $d['proximo_contato'] ?? null;
            if ($prox === '' ) $prox = null;
            if ($prox !== null && (!data_valida($prox) || $prox < $data)) falha('O próximo contato precisa ser depois da data do contato.');
            $consultor = (int)($d['consultor_id'] ?? $uid);
            if (!$na_equipe($consultor)) falha('Você só pode registrar contatos para você ou para a sua equipe.', 403);
            // A mesma pessoa não cadastra de novo, como cliente novo, um CPF que já é dela:
            // o novo contato é registrado pela ficha do cliente ("retorno"). Outra pessoa pode cadastrar.
            // Depois de um contrato fechado, o CPF fica livre de novo (cliente "inativo").
            if (!$id && empty($d['retorno'])) {
                $s = db()->prepare('SELECT resultado, perdido FROM acionamentos WHERE cpf = ? AND consultor_id = ? ORDER BY data_contato DESC, id DESC LIMIT 1');
                $s->execute([$cpf, $consultor]);
                $ul = $s->fetch();
                $ultimo = $ul ? $ul['resultado'] : false;
                if ($ul && $ul['perdido'] !== null) $ultimo = false;
                if ($ultimo !== false && $ultimo !== 'fechou' && $ultimo !== 'nao_atendeu') falha(($consultor === $uid ? 'Você já cadastrou este cliente.' : 'Este cliente já está cadastrado para esta pessoa.') . ' Para registrar um novo contato, abra a ficha do cliente e use "Registrar contato".');
            }
            // contrato fechado: ADE e valor do contrato são obrigatórios
            $ade = null; $valor = null;
            if ($resultado === 'fechou') {
                $ade = texto($d['ade'] ?? null, 30);
                if (!$ade) falha('Informe a ADE do contrato.');
                $valor = valor_monetario($d['valor'] ?? null);
                if ($valor === null || $valor <= 0) falha('Informe o valor do contrato.');
            }
            // telefone do cliente é obrigatório em todo contato novo (é dele que sai o botão "Ligar")
            $telDig = preg_replace('/\D/', '', (string)($d['telefone'] ?? ''));
            if (!$id && (strlen($telDig) < 10 || strlen($telDig) > 11)) falha('Informe o telefone do cliente com DDD.');
            // Telefone do cliente 2 e 3: opcionais; se preenchidos, com DDD
            $telExtra = [];
            foreach (['telefone2' => 2, 'telefone3' => 3] as $k => $n) {
                $tx = texto($d[$k] ?? null, 30); $dg = preg_replace('/\D/', '', (string)$tx);
                if ($tx !== null && $dg !== '' && (strlen($dg) < 10 || strlen($dg) > 11)) falha("Informe o Telefone do cliente $n com DDD (ou deixe em branco).");
                $telExtra[] = $dg === '' ? null : $tx;
            }
            $valores = [$cpf, texto($d['nome_cliente'] ?? null, 150), texto($d['telefone'] ?? null, 30), $telExtra[0], $telExtra[1], $data, $resultado, $canal, $prox, texto($d['observacao'] ?? null, 2000), $ade, $valor, $consultor];
            $pdo = db();
            $pdo->beginTransaction();
            if ($id) {
                $antes = buscar_acionamento($id);
                if (!$antes || !$na_equipe($antes['consultor_id'])) falha('Registro não encontrado.', 404);
                if ((int)$antes['consultor_id'] !== $consultor) falha('Para mudar o responsável pelo cliente, use "Transferir cliente". Assim a mudança fica registrada para todos.');
                $pdo->prepare('UPDATE acionamentos SET cpf = ?, nome_cliente = ?, telefone = ?, telefone2 = ?, telefone3 = ?, data_contato = ?, resultado = ?, canal = ?, proximo_contato = ?, observacao = ?, ade = ?, valor = ?, consultor_id = ?, atualizado_em = ?, atualizado_por = ? WHERE id = ?')
                    ->execute(array_merge($valores, [agora(), $uid, $id]));
                registrar_historico($id, 'alterou', $antes, buscar_acionamento($id), $uid);
            } else {
                $t = agora();
                // cliente trazido de outro sistema: entra direto na fase em que já estava
                $faseImp = null; $peso = null;
                if (isset($d['fase_importada']) && $d['fase_importada'] !== '' && $d['fase_importada'] !== null) {
                    $faseImp = (int)$d['fase_importada'];
                    if ($faseImp < 1 || $faseImp > 30) falha('Escolha a fase em que o cliente já está.');
                    $s = $pdo->prepare('SELECT * FROM (' . SQL_FASE . ' WHERE a.cpf = ? AND a.data_contato <= ?) t ORDER BY t.data_contato DESC, t.id DESC LIMIT 1');
                    $s->execute([$cpf, $data]);
                    $ant = $s->fetch();
                    $faseAntes = (!$ant || $ant['resultado'] === 'fechou') ? 0 : (int)$ant['fase'];
                    $peso = max($faseImp - $faseAntes, 0);
                }
                $pdo->prepare('INSERT INTO acionamentos (cpf, nome_cliente, telefone, telefone2, telefone3, data_contato, resultado, canal, proximo_contato, observacao, ade, valor, consultor_id, fase_importada, peso_fase, criado_em, atualizado_em, atualizado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute(array_merge($valores, [$faseImp, $peso, $t, $t, $uid]));
                $id = (int)$pdo->lastInsertId();
                registrar_historico($id, 'criou', null, buscar_acionamento($id), $uid);
            }
            cliente_atualizar($cpf, $valores[1], [$valores[2], $valores[3], $valores[4]], $uid);   // cadastro único do cliente (Telefone 1, 2 e 3, nessa ordem)
            $pdo->commit();
            if ($resultado === 'fechou') { try { dna_sincronizar_valores([$id]); } catch (Throwable $e) { /* a conferência não impede o registro */ } }
            enviar(acion_publico(buscar_acionamento($id)));

        case 'dadosCliente':
            // Para reaproveitar o cadastro: devolve só nome e telefone já cadastrados (por qualquer pessoa)
            // e quantos contatos o CPF já teve. Observações e responsáveis de outras equipes não saem daqui.
            $cpf = preg_replace('/\D/', '', (string)($req['cpf'] ?? ''));
            if (!cpf_valido($cpf)) enviar(['existe' => false]);
            $s = db()->prepare('SELECT nome_cliente, telefone, consultor_id, resultado, peso_fase, perdido FROM acionamentos WHERE cpf = ? ORDER BY data_contato DESC, id DESC');
            $s->execute([$cpf]);
            $linhas = $s->fetchAll();
            $s = db()->prepare('SELECT nome_cliente, telefone FROM refins WHERE cpf = ? ORDER BY id DESC');
            $s->execute([$cpf]);
            $refs = $s->fetchAll();
            $nome = null; $tel = null;
            foreach (array_merge($linhas, $refs) as $l) {
                if ($nome === null && $l['nome_cliente']) $nome = $l['nome_cliente'];
                if ($tel === null && $l['telefone']) $tel = $l['telefone'];
            }
            // cadastro único do cliente (carteira): é atualizado a cada contato, então o nome e o telefone mais recentes vêm daqui
            $c = db()->prepare('SELECT nome_cliente, telefone1, telefone2, telefone3 FROM carteira WHERE cpf = ?');
            $c->execute([$cpf]);
            $cr = $c->fetch();
            $noCart = $cr && !$linhas && !$refs;   // só está no cadastro (carteira importada ou outra aba), sem contato nem refin
            $telefones = $tel ? [$tel] : [];
            if ($cr) {
                if ($cr['nome_cliente']) $nome = $cr['nome_cliente'];
                $tc = $cr['telefone1'] ?: ($cr['telefone2'] ?: $cr['telefone3']);
                if ($tc) $tel = $tc;
                $tcs = array_values(array_filter([$cr['telefone1'], $cr['telefone2'], $cr['telefone3']], function ($x) { return $x !== null && $x !== ''; }));
                if ($tcs) $telefones = $tcs;   // os 3 telefones do cadastro, na ordem
            }
            // Base DNA: as propostas digitadas desse CPF (completa o nome se ainda faltar)
            $s = db()->prepare('SELECT proposta, data_implantacao, cliente, produto, status, situacao, valor, loja_nome FROM dna_base WHERE cpf = ? ORDER BY data_implantacao DESC, proposta DESC LIMIT 6');
            $s->execute([$cpf]);
            $dnaP = $s->fetchAll();
            $s = db()->prepare('SELECT COUNT(*) FROM dna_base WHERE cpf = ?'); $s->execute([$cpf]); $dnaN = (int)$s->fetchColumn();
            if ($nome === null && $dnaP && $dnaP[0]['cliente']) $nome = $dnaP[0]['cliente'];
            $dna = $dnaN ? ['total' => $dnaN, 'propostas' => array_map(function ($p) { return ['proposta' => $p['proposta'], 'data' => $p['data_implantacao'], 'produto' => $p['produto'], 'status' => $p['status'], 'situacao' => $p['situacao'], 'valor' => $p['valor'] === null ? null : (float)$p['valor'], 'loja' => $p['loja_nome']]; }, $dnaP)] : null;
            // responsáveis da equipe com o cliente em aberto (o último contato da pessoa não foi "Fechou")
            $daEquipe = []; $vistos = [];
            foreach ($linhas as $l) {
                $c = (string)$l['consultor_id'];
                if (isset($vistos[$c])) continue;
                $vistos[$c] = true;
                if ($na_equipe($l['consultor_id']) && $l['perdido'] === null && !in_array($l['resultado'], ['fechou', 'nao_atendeu'], true)) $daEquipe[$c] = true;
            }
            // fase do próximo contato: recomeça em 1 depois de um "Fechou"
            $noCiclo = 0;
            foreach ($linhas as $l) { if ($l['resultado'] === 'fechou' || $l['perdido'] !== null) break; $noCiclo += $l['peso_fase'] !== null ? (int)$l['peso_fase'] : ($l['resultado'] !== 'nao_atendeu' ? 1 : 0); }
            $ultimoFechou = count($linhas) > 0 && $linhas[0]['resultado'] === 'fechou';
            $ultimoPerdido = count($linhas) > 0 && $linhas[0]['perdido'] !== null;
            // aviso: o CPF já está em Oportunidades perdidas (só tipo, motivo e data)
            $o = db()->prepare('SELECT tipo, motivo, data_insercao FROM oportunidades WHERE cpf = ? ORDER BY id DESC LIMIT 1');
            $o->execute([$cpf]);
            $op = $o->fetch(PDO::FETCH_ASSOC) ?: null;
            enviar(['existe' => count($linhas) > 0 || count($refs) > 0, 'na_carteira' => (bool)$noCart, 'dna' => $dna, 'total_contatos' => count($linhas),
                'proxima_fase' => ($ultimoFechou || $ultimoPerdido) ? 1 : $noCiclo + 1, 'fase_atual' => ($ultimoFechou || $ultimoPerdido) ? 0 : $noCiclo, 'ultimo_fechou' => $ultimoFechou,
                'ultimo_perdido' => $ultimoPerdido, 'oportunidade' => $op,
                'nome_cliente' => $nome, 'telefone' => $tel, 'telefones' => $telefones, 'responsaveis_equipe' => array_map('strval', array_keys($daEquipe))]);

        case 'atualizarTelefone':
            // completa o telefone de um cliente da equipe (todos os contatos do CPF que a pessoa enxerga)
            $cpf = preg_replace('/\D/', '', (string)($req['cpf'] ?? ''));
            $tel = texto($req['telefone'] ?? null, 30);
            $dig = preg_replace('/\D/', '', (string)$tel);
            if (!cpf_valido($cpf)) falha('CPF inválido.');
            if (strlen($dig) < 10 || strlen($dig) > 11) falha('Informe o telefone do cliente com DDD.');
            $ph = implode(',', array_fill(0, count($equipe), '?'));
            $s = db()->prepare("SELECT * FROM acionamentos WHERE cpf = ? AND consultor_id IN ($ph)");
            $s->execute(array_merge([$cpf], $equipe));
            $linhas = $s->fetchAll();
            if (!$linhas) falha('Cliente não encontrado.', 404);
            $pdo = db();
            $pdo->beginTransaction();
            $up = $pdo->prepare('UPDATE acionamentos SET telefone = ?, atualizado_em = ?, atualizado_por = ? WHERE id = ?');
            foreach ($linhas as $l) {
                if ($l['telefone'] === $tel) continue;
                $up->execute([$tel, agora(), $uid, $l['id']]);
                registrar_historico($l['id'], 'alterou', $l, buscar_acionamento($l['id']), $uid);
            }
            cliente_atualizar($cpf, null, $tel, $uid);
            $pdo->commit();
            enviar(null);

        case 'excluirAcionamento':
            if (!$master) falha('Somente o Master pode excluir registros.', 403);
            $id = (int)($req['id'] ?? 0);
            $antes = buscar_acionamento($id);
            if (!$antes) falha('Registro não encontrado.', 404);
            db()->beginTransaction();
            db()->prepare('DELETE FROM acionamentos WHERE id = ?')->execute([$id]);
            registrar_historico($id, 'excluiu', $antes, null, $uid);
            db()->commit();
            enviar(null);

        case 'contarDoConsultor':
            $id = (int)($req['id'] ?? 0);
            if (!$na_equipe($id)) enviar(0);
            $s = db()->prepare('SELECT COUNT(*) FROM acionamentos WHERE consultor_id = ?');
            $s->execute([$id]);
            enviar((int)$s->fetchColumn());

        case 'salvarPerfil':
            if (!$gestor) falha('Você não tem permissão para alterar usuários.', 403);
            $id = (int)($req['id'] ?? 0);
            $c = is_array($req['campos'] ?? null) ? $req['campos'] : [];
            $atual = buscar_perfil($id);
            if (!$atual) falha('Usuário não encontrado.', 404);
            if (!$master && ($id === $uid || !$na_equipe($id) || !$abaixo_de_mim($atual['nivel']))) falha('Você só pode alterar pessoas da sua equipe.', 403);
            $nivel = (string)($c['nivel'] ?? $atual['nivel']);
            $ativo = array_key_exists('ativo', $c) ? (bool)$c['ativo'] : (bool)(int)$atual['ativo'];
            $sup = array_key_exists('superior_id', $c) ? ($c['superior_id'] === null || $c['superior_id'] === '' ? null : (int)$c['superior_id']) : ($atual['superior_id'] === null ? null : (int)$atual['superior_id']);
            $loja = array_key_exists('loja_id', $c) ? loja_valida($c['loja_id']) : ($atual['loja_id'] === null ? null : (int)$atual['loja_id']);
            $sup = regional_da_loja($nivel, $loja) ?? $sup;
            if (!$master) {
                if (!$abaixo_de_mim($nivel)) falha('Você só pode definir níveis abaixo do seu.', 403);
                if (array_key_exists('loja_id', $c) && !$loja_permitida($loja)) falha('Escolha uma loja da sua regional.', 403);
                if ($sup === null || !$na_equipe($sup)) falha('Escolha um superior da sua equipe.');
            }
            $sup = validar_hierarquia($id, $nivel, $sup, $ativo, $atual, $perfis);
            $nome = texto($c['nome'] ?? $atual['nome'], 150) ?? '';
            $pdo = db();
            $pdo->beginTransaction();
            $codigo = $nivel === 'regional' ? (array_key_exists('codigo', $c) ? codigo_regional($c['codigo']) : ($atual['codigo'] ?? null)) : null;
            $pdo->prepare('UPDATE perfis SET nome = ?, nivel = ?, superior_id = ?, loja_id = ?, codigo = ?, ativo = ? WHERE id = ?')->execute([$nome, $nivel, $sup, $loja, $codigo, $ativo ? 1 : 0, $id]);
            // quem estava abaixo e ficou com nível igual ou maior perde o vínculo
            if (nivel_n($nivel) < nivel_n($atual['nivel'])) {
                $abaixo = array_values(array_filter(NIVEIS, function ($n) use ($nivel) { return nivel_n($n) >= nivel_n($nivel); }));
                $ph = implode(',', array_fill(0, count($abaixo), '?'));
                $pdo->prepare("UPDATE perfis SET superior_id = NULL WHERE superior_id = ? AND nivel IN ($ph)")->execute(array_merge([$id], $abaixo));
            }
            $herdou = herdar_loja($id, $uid);
            // supervisor desligado numa loja que já tem outro supervisor ativo: a carteira vai direto para ele
            if ($atual['nivel'] === 'supervisor' && (int)$atual['ativo'] && !$ativo && $loja !== null) {
                $q = $pdo->prepare("SELECT id FROM perfis WHERE loja_id = ? AND nivel = 'supervisor' AND ativo = 1 AND id <> ? ORDER BY id LIMIT 1");
                $q->execute([$loja, $id]);
                $outro = $q->fetchColumn();
                if ($outro) $herdou = herdar_loja((int)$outro, $uid) + ['para' => (string)$outro];
            }
            $pdo->commit();
            enviar(perfil_publico(buscar_perfil($id)) + ['herdou' => $herdou]);

        case 'criarUsuario':
            if (!$gestor) falha('Você não tem permissão para cadastrar usuários.', 403);
            $email = strtolower(trim((string)($req['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) falha('E-mail inválido.');
            $nome = texto($req['nome'] ?? null, 150);
            if (!$nome) falha('Informe o nome.');
            $senha = (string)($req['senha'] ?? '');
            if (strlen($senha) < 8) falha('A senha provisória precisa ter pelo menos 8 caracteres.');
            $nivel = (string)($req['nivel'] ?? 'consultor');
            $sup = isset($req['superior_id']) && $req['superior_id'] !== '' && $req['superior_id'] !== null ? (int)$req['superior_id'] : null;
            $loja = loja_valida($req['loja_id'] ?? null);
            $sup = regional_da_loja($nivel, $loja) ?? $sup;
            if (!$master) {
                if (!$abaixo_de_mim($nivel)) falha('Você só pode cadastrar pessoas com nível abaixo do seu.', 403);
                if (!$loja_permitida($loja)) falha('Escolha uma loja da sua regional.', 403);
                if ($sup === null || !$na_equipe($sup)) falha('Escolha um superior da sua equipe.');
            }
            $sup = validar_hierarquia(null, $nivel, $sup, true, null, $perfis);
            $s = db()->prepare('SELECT COUNT(*) FROM perfis WHERE email = ?');
            $s->execute([$email]);
            if ((int)$s->fetchColumn()) falha('Já existe um usuário com este e-mail.');
            $pdo = db();
            $pdo->beginTransaction();
            $codigo = $nivel === 'regional' ? codigo_regional($req['codigo'] ?? null) : null;
            $pdo->prepare('INSERT INTO perfis (nome, email, senha_hash, nivel, superior_id, loja_id, codigo, ativo, trocar_senha, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1, ?)')
                ->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $nivel, $sup, $loja, $codigo, agora()]);
            $novoId = (int)$pdo->lastInsertId();
            $herdou = herdar_loja($novoId, $uid);
            $pdo->commit();
            enviar(perfil_publico(buscar_perfil($novoId)) + ['herdou' => $herdou]);

        case 'lojas':
            enviar(array_map(function ($l) {
                return ['id' => (string)$l['id'], 'nome' => $l['nome'], 'codigo' => $l['codigo'], 'regional_id' => $l['regional_id'] === null ? null : (string)$l['regional_id']];
            }, db()->query('SELECT id, nome, codigo, regional_id FROM lojas ORDER BY nome')->fetchAll()));

        case 'salvarLoja':
            if (!$master) falha('Somente o Master cadastra lojas.', 403);
            $nome = texto($req['nome'] ?? null, 150);
            if (!$nome) falha('Informe o nome da loja.');
            $codigo = texto($req['codigo'] ?? null, 30);
            $id = isset($req['id']) && $req['id'] ? (int)$req['id'] : null;
            // a regional é fixa da loja: quem for supervisor dela passa a responder a essa regional
            $reg = null;
            if (isset($req['regional_id']) && $req['regional_id'] !== '' && $req['regional_id'] !== null) {
                $s = db()->prepare("SELECT id FROM perfis WHERE id = ? AND nivel = 'regional'");
                $s->execute([(int)$req['regional_id']]);
                $reg = $s->fetchColumn();
                if (!$reg) falha('Regional não encontrada.');
                $reg = (int)$reg;
            }
            $pdo = db();
            $pdo->beginTransaction();
            if ($id) {
                $pdo->prepare('UPDATE lojas SET nome = ?, codigo = ?, regional_id = ? WHERE id = ?')->execute([$nome, $codigo, $reg, $id]);
            } else {
                $pdo->prepare('INSERT INTO lojas (nome, codigo, regional_id, criado_em) VALUES (?, ?, ?, ?)')->execute([$nome, $codigo, $reg, agora()]);
                $id = (int)$pdo->lastInsertId();
            }
            if ($reg) $pdo->prepare("UPDATE perfis SET superior_id = ? WHERE loja_id = ? AND nivel = 'supervisor'")->execute([$reg, $id]);
            $pdo->commit();
            enviar(['id' => (string)$id, 'nome' => $nome, 'codigo' => $codigo, 'regional_id' => $reg === null ? null : (string)$reg]);

        case 'excluirLoja':
            if (!$master) falha('Somente o Master exclui lojas.', 403);
            $id = (int)($req['id'] ?? 0);
            $s = db()->prepare('SELECT COUNT(*) FROM perfis WHERE loja_id = ?');
            $s->execute([$id]);
            if ((int)$s->fetchColumn()) falha('Esta loja ainda tem pessoas ligadas a ela. Troque a loja dessas pessoas antes de excluir.');
            db()->prepare('DELETE FROM lojas WHERE id = ?')->execute([$id]);
            enviar(null);

        case 'redefinirSenha':
            if (!$gestor) falha('Você não tem permissão para redefinir senhas.', 403);
            $id = (int)($req['id'] ?? 0);
            $alvo = buscar_perfil($id);
            if (!$master && (!$alvo || $id === $uid || !$na_equipe($id) || !$abaixo_de_mim($alvo['nivel']))) falha('Você só pode redefinir a senha de pessoas da sua equipe.', 403);
            $senha = (string)($req['senha'] ?? '');
            if (strlen($senha) < 8) falha('A senha provisória precisa ter pelo menos 8 caracteres.');
            if (!buscar_perfil($id)) falha('Usuário não encontrado.', 404);
            db()->prepare('UPDATE perfis SET senha_hash = ?, trocar_senha = 1 WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $id]);
            enviar(null);

        case 'transferirClientes':
            // Supervisor, Regional, Superintendente e Master transferem clientes dentro da própria equipe
            // (para si ou para outra pessoa). Cada transferência fica registrada, com motivo.
            if (nivel_n($me['nivel']) < 1) falha('Só supervisores e níveis acima podem transferir clientes.', 403);
            if ($me['nivel'] === 'coordenador' || $me['nivel'] === 'qualidade') falha('Seu cargo não tem acesso às transferências.', 403);
            $motivo = texto($req['motivo'] ?? null, 300);
            if (!$motivo || strlen($motivo) < 3) falha('Escreva o motivo da transferência.');
            $para = array_values(array_unique(array_map('intval', (array)($req['para'] ?? []))));
            if (!$para) falha('Escolha para quem vão os clientes.');
            $por_id = [];
            foreach ($perfis as $p) $por_id[(int)$p['id']] = $p;
            foreach ($para as $pid) {
                if (!isset($por_id[$pid]) || !(int)$por_id[$pid]['ativo'] || !$na_equipe($pid)) falha('Só é possível transferir para pessoas ativas da sua equipe.', 403);
            }
            $de = isset($req['de']) && $req['de'] !== null && $req['de'] !== '' ? (int)$req['de'] : null;
            if ($de !== null && !$na_equipe($de)) falha('Esta pessoa não faz parte da sua equipe.', 403);
            $pdo = db();
            if (!empty($req['todos'])) {
                if ($de === null) falha('Escolha de quem são os clientes.');
                $s = $pdo->prepare('SELECT cpf FROM acionamentos WHERE consultor_id = ? UNION SELECT cpf FROM refins WHERE consultor_id = ?');
                $s->execute([$de, $de]);
                $cpfs = $s->fetchAll(PDO::FETCH_COLUMN);
            } else {
                $cpfs = [];
                foreach ((array)($req['cpfs'] ?? []) as $c) { $c = preg_replace('/\D/', '', (string)$c); if (strlen($c) === 11) $cpfs[$c] = true; }
                $cpfs = array_keys($cpfs);
            }
            if (!$cpfs) falha('Nenhum cliente selecionado.');
            if (count($cpfs) > 5000) falha('Transfira no máximo 5.000 clientes por vez.');
            $ph = implode(',', array_fill(0, count($equipe), '?'));
            $sel = $pdo->prepare("SELECT * FROM acionamentos WHERE cpf = ? AND consultor_id IN ($ph)" . ($de !== null ? ' AND consultor_id = ?' : '') . ' ORDER BY data_contato DESC, id DESC');
            $up = $pdo->prepare('UPDATE acionamentos SET consultor_id = ?, atualizado_em = ?, atualizado_por = ? WHERE id = ?');
            $selR = $pdo->prepare("SELECT * FROM refins WHERE cpf = ? AND consultor_id IN ($ph)" . ($de !== null ? ' AND consultor_id = ?' : ''));
            $upR = $pdo->prepare('UPDATE refins SET consultor_id = ?, atualizado_em = ?, atualizado_por = ? WHERE id = ?');
            $log = $pdo->prepare('INSERT INTO transferencias (cpf, nome_cliente, de_id, para_id, feito_por, motivo, registros, em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $t = agora();
            $i = 0; $clientes = 0;
            $pdo->beginTransaction();
            foreach ($cpfs as $cpf) {
                $args = array_merge([$cpf], $equipe, $de !== null ? [$de] : []);
                $sel->execute($args);
                $linhas = $sel->fetchAll();
                $selR->execute($args);
                $linhasR = $selR->fetchAll();
                $destino = $para[$i % count($para)];
                $grupos = [];
                $nome = null;
                foreach ($linhas as $l) {
                    if ($nome === null && $l['nome_cliente']) $nome = $l['nome_cliente'];
                    if ((int)$l['consultor_id'] !== $destino) $grupos[(int)$l['consultor_id']]['a'][] = $l;
                }
                foreach ($linhasR as $l) {   // os refins do cliente acompanham a transferência
                    if ($nome === null && $l['nome_cliente']) $nome = $l['nome_cliente'];
                    if ((int)$l['consultor_id'] !== $destino) $grupos[(int)$l['consultor_id']]['r'][] = $l;
                }
                if (!$grupos) continue;
                foreach ($grupos as $origem => $g) {
                    foreach ($g['a'] ?? [] as $antes) {
                        $up->execute([$destino, $t, $uid, $antes['id']]);
                        registrar_historico($antes['id'], 'alterou', $antes, buscar_acionamento($antes['id']), $uid);
                    }
                    foreach ($g['r'] ?? [] as $antes) {
                        $upR->execute([$destino, $t, $uid, $antes['id']]);
                        registrar_historico_refin($antes['id'], 'alterou', $antes, buscar_refin($antes['id']), $uid);
                    }
                    $log->execute([$cpf, $nome, $origem, $destino, $uid, $motivo, count($g['a'] ?? []) + count($g['r'] ?? []), $t]);
                }
                $i++; $clientes++;
            }
            if (!$clientes) { $pdo->rollBack(); falha('Nenhum desses clientes está na sua equipe, ou eles já são da pessoa escolhida.'); }
            $pdo->commit();
            enviar(['clientes' => $clientes]);

        case 'importarCarteira':
            // carteira da empresa (só Master): CPF, nome e até 3 telefones. Não é contato, não tem consultor nem fase.
            if (!$master) falha('Somente o Master importa a carteira.', 403);
            $linhas = is_array($req['linhas'] ?? null) ? $req['linhas'] : [];
            if (!$linhas) falha('Nenhuma linha para importar.');
            if (count($linhas) > 1000) falha('Envie no máximo 1000 linhas por vez.');
            $pdo = db();
            $sel = $pdo->prepare('SELECT * FROM carteira WHERE cpf = ?');
            $ins = $pdo->prepare('INSERT INTO carteira (cpf, nome_cliente, telefone1, telefone2, telefone3, criado_em, atualizado_em, atualizado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $upd = $pdo->prepare('UPDATE carteira SET nome_cliente = ?, telefone1 = ?, telefone2 = ?, telefone3 = ?, atualizado_em = ?, atualizado_por = ? WHERE id = ?');
            $out = [];
            $pdo->beginTransaction();
            foreach ($linhas as $i => $l) {
                $n = (int)($l['linha'] ?? ($i + 1));
                $cpf = str_pad(preg_replace('/\D/', '', (string)($l['cpf'] ?? '')), 11, '0', STR_PAD_LEFT);
                if (!cpf_valido($cpf)) { $out[] = ['linha' => $n, 'ok' => false, 'erro' => 'CPF inválido']; continue; }
                // telefone vazio ou inválido é ignorado: o importante é CPF e nome
                $tels = [];
                foreach (['telefone1', 'telefone2', 'telefone3'] as $k) {
                    $t = texto($l[$k] ?? null, 30);
                    $d = preg_replace('/\D/', '', (string)$t);
                    $tels[] = (strlen($d) >= 10 && strlen($d) <= 11) ? $t : null;
                }
                $nome = texto($l['nome'] ?? null, 150);
                $t = agora();
                $sel->execute([$cpf]);
                $ja = $sel->fetch();
                if ($ja) {   // já existe: atualiza só o que veio preenchido
                    $upd->execute([$nome ?: $ja['nome_cliente'], $tels[0] ?: $ja['telefone1'], $tels[1] ?: $ja['telefone2'], $tels[2] ?: $ja['telefone3'], $t, $uid, $ja['id']]);
                    $out[] = ['linha' => $n, 'ok' => true, 'novo' => false];
                } else {
                    $ins->execute([$cpf, $nome, $tels[0], $tels[1], $tels[2], $t, $t, $uid]);
                    $out[] = ['linha' => $n, 'ok' => true, 'novo' => true];
                }
            }
            $pdo->commit();
            enviar($out);

        case 'salvarParcialMix':
        case 'salvarParcialDesafio':
        case 'salvarParcialCnc':
        case 'salvarParcialBaldes':
            // parciais (superintendente e Master): lidas da planilha no navegador
            $tipo = ['salvarParcialMix' => 'mix', 'salvarParcialDesafio' => 'desafio', 'salvarParcialCnc' => 'cnc', 'salvarParcialBaldes' => 'baldes'][$acao];
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master atualizam as parciais.', 403);
            $d = $tipo === 'mix' ? parcial_mix_valida($req['dados'] ?? null) : ($tipo === 'baldes' ? parcial_baldes_valida($req['dados'] ?? null) : parcial_desafio_valida($req['dados'] ?? null, $tipo === 'cnc' ? 'Parcial CNC' : 'Desafio do dia'));
            parcial_gravar('parcial_' . $tipo, $d, texto($req['arquivo'] ?? null, 150), $uid);
            enviar(['ok' => true]);

        case 'limparParcial':
            // apaga a versão publicada (a aba fica vazia até a próxima publicação)
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master limpam as parciais.', 403);
            $tipo = (string)($req['tipo'] ?? '');
            if (!in_array($tipo, ['mix', 'desafio', 'cnc', 'baldes', 'acumulado', 'digitadas', 'nm', 'magico'], true)) falha('Parcial inválida.');
            $id = db()->query("SELECT id FROM parcial_$tipo ORDER BY id DESC LIMIT 1")->fetchColumn();
            if (!$id) falha('Não há nada publicado para limpar.');
            db()->exec("DELETE FROM parcial_$tipo");
            enviar(['ok' => true]);

        case 'extrMeses':
            // o mês atual do Acumulado CNC e do Número mágico e os meses fechados (com o que cada um tem guardado)
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $fech = [];
            foreach (db()->query('SELECT tipo, mes, atualizado_em, fechado_em, fechado_por FROM extr_meses ORDER BY mes DESC')->fetchAll() as $r) {
                $m = $r['mes']; $fech[$m] = $fech[$m] ?? ['mes' => $m, 'acumulado' => false, 'nm' => false, 'fechado_em' => null, 'fechado_por' => null];
                $fech[$m][$r['tipo']] = true; $fech[$m]['fechado_em'] = str_replace(' ', 'T', (string)$r['fechado_em']); $fech[$m]['fechado_por'] = $r['fechado_por'] ? nome_pessoa($r['fechado_por']) : null;
            }
            enviar(['atual' => max(extr_mes_atual('acumulado'), extr_mes_atual('nm')), 'atual_acumulado' => extr_mes_atual('acumulado'), 'atual_nm' => extr_mes_atual('nm'), 'fechados' => array_values($fech)]);

        case 'extrVerMes':
            // um mês fechado (só para ver): o Acumulado CNC e o planejamento do Número mágico daquele mês
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $mes = (string)($req['mes'] ?? ''); $out = ['mes' => $mes, 'acumulado' => null, 'nm' => null];
            $s = db()->prepare('SELECT * FROM extr_meses WHERE mes = ?'); $s->execute([$mes]);
            foreach ($s->fetchAll() as $r) $out[$r['tipo']] = json_decode($r['dados'], true) + ['atualizado_em' => str_replace(' ', 'T', (string)$r['atualizado_em']), 'arquivo' => $r['arquivo'], 'fechado' => true];
            if (!$out['acumulado'] && !$out['nm']) falha('Mês não encontrado.', 404);
            if (preg_match('/^\d{4}-\d{2}$/', $mes)) { $ac = nc_mesclar_acum($out['acumulado'], $mes); if ($ac) $out['acumulado'] = $ac + ['fechado' => true]; }
            enviar($out);

        case 'extrIniciarMes':
            // "Começar o próximo mês": guarda o mês atual (Acumulado CNC e Número mágico) nos meses fechados e deixa as duas abas prontas para o mês novo
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master viram o mês da aba Dados.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês inválido.');
            // 03/11/2026: cada aba vira o próprio mês ("tipos": acumulado e/ou nm; sem nada = as duas)
            $tipos = array_values(array_intersect(array_keys(EXTR_TIPOS), is_array($req['tipos'] ?? null) ? $req['tipos'] : array_keys(EXTR_TIPOS)));
            if (!$tipos) falha('Escolha a aba.');
            $atual = max(array_map('extr_mes_atual', $tipos));
            if ($mes <= $atual) falha('Escolha um mês depois de ' . $atual . '.');
            $guard = [];
            foreach (EXTR_TIPOS as $t => $tab) { if (!in_array($t, $tipos, true)) continue; $g = extr_arquivar($t, $uid); if ($g) $guard[] = $t; db()->exec("DELETE FROM $tab");
                db()->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['extr_mes_' . $t]); db()->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['extr_mes_' . $t, $mes]); }
            enviar(['ok' => true, 'mes' => $mes, 'guardados' => $guard, 'anterior' => $atual]);

        case 'extrReabrir':
            // volta um mês fechado para ser o atual (o que estava aberto vai para os fechados)
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master reabrem meses da aba Dados.', 403);
            $mes = (string)($req['mes'] ?? '');
            $s = db()->prepare('SELECT * FROM extr_meses WHERE mes = ?'); $s->execute([$mes]); $rows = $s->fetchAll();
            $tipos = array_values(array_intersect(array_keys(EXTR_TIPOS), is_array($req['tipos'] ?? null) ? $req['tipos'] : array_keys(EXTR_TIPOS)));
            $rows = array_values(array_filter($rows, function ($r) use ($tipos) { return in_array($r['tipo'], $tipos, true); }));
            if (!$rows) falha('Mês não encontrado.', 404);
            $tipos = array_values(array_unique(array_column($rows, 'tipo')));   // só as abas que esse mês tem guardadas
            foreach (EXTR_TIPOS as $t => $tab) {
                if (!in_array($t, $tipos, true)) continue;
                extr_arquivar($t, $uid); db()->exec("DELETE FROM $tab");
                foreach ($rows as $r) if ($r['tipo'] === $t) db()->prepare("INSERT INTO $tab (dados, arquivo, criado_em, criado_por) VALUES (?, ?, ?, ?)")->execute([$r['dados'], $r['arquivo'], $r['atualizado_em'] ?: agora(), $uid]);
                db()->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['extr_mes_' . $t]); db()->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['extr_mes_' . $t, $mes]);
            }
            foreach ($tipos as $t) db()->prepare('DELETE FROM extr_meses WHERE tipo = ? AND mes = ?')->execute([$t, $mes]);
            enviar(['ok' => true, 'mes' => $mes, 'tipos' => $tipos]);

        case 'salvarAcumuladoCnc':
            // Dados › Acumulado CNC: só superintendente e Master (guarda só a versão atual)
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master enviam a extração.', 403);
            $onde = extr_gravar_acumulado(parcial_acumulado_valida($req['dados'] ?? null), texto($req['arquivo'] ?? null, 150), $uid);
            enviar(['ok' => true, 'onde' => $onde]);

        case 'ncConsig':
            // Dados › Consignado INSS / Consignado Privado (Novo Consig): as propostas pagas no mês
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $prod = (string)($req['produto'] ?? ''); if (!isset(NC_PRODUTOS[$prod])) falha('Produto inválido.');
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');
            $pdo = db();
            $meses = $pdo->prepare('SELECT DISTINCT SUBSTR(pago_em, 1, 7) FROM nc_consig WHERE produto = ? AND pago_em IS NOT NULL'); $meses->execute([$prod]);
            $ms = array_values(array_filter(array_map('strval', $meses->fetchAll(PDO::FETCH_COLUMN)))); if (!in_array(date('Y-m'), $ms, true)) $ms[] = date('Y-m'); rsort($ms);
            $s = $pdo->prepare('SELECT * FROM nc_consig WHERE produto = ? AND pago_em >= ? AND pago_em < ? ORDER BY pago_em, ade');
            $s->execute([$prod, $mes . '-01', date('Y-m-01', strtotime($mes . '-01 +1 month'))]);
            $ls = [];
            foreach ($s->fetchAll() as $r) $ls[] = [substr((string)$r['pago_em'], 0, 16), substr((string)$r['digitado_em'], 0, 16), (string)$r['ade'], nc_cod($r['loja']), (string)($r['nome_loja'] ?? ''),
                nc_quem($r['digitador_cpf']), (string)($r['servico'] ?? ''), round((float)$r['valor'], 2), round((float)$r['valor_bruto'], 2), nc_joy_nome($r['digitador_cpf'])];
            $ult = json_decode((string)$pdo->query("SELECT valor FROM sistema WHERE chave = 'nc_ultimo'")->fetchColumn(), true);
            // documentos baixados de cada proposta (antifraude)
            $docs = []; $ades = array_map(function ($l) { return $l[2]; }, $ls);
            foreach (array_chunk($ades, 400) as $ch) { $q = $pdo->prepare('SELECT ade, COUNT(*) FROM nc_anexos WHERE ade IN (' . implode(',', array_fill(0, count($ch), '?')) . ') GROUP BY ade'); $q->execute($ch); foreach ($q->fetchAll(PDO::FETCH_NUM) as $r) $docs[(string)$r[0]] = (int)$r[1];
                $q = $pdo->prepare('SELECT ade FROM nc_anexos_buscas WHERE ade IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $q->execute($ch); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $a) if (!isset($docs[(string)$a])) $docs[(string)$a] = 0; }
            enviar(['produto' => $prod, 'mes' => $mes, 'meses' => $ms, 'linhas' => $ls, 'ultimo' => $ult ?: null, 'docs' => (object)$docs]);

        case 'docPropostas':
            // Dados › Documentos propostas (04/11/2026): as propostas do mês de cada produto e os documentos guardados de cada uma
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $tipo = (string)($req['tipo'] ?? 'cnc'); if (!in_array($tipo, ['cnc', 'inss', 'privado', 'seg'], true)) $tipo = 'cnc';
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');
            $pdo = db(); $fimM = date('Y-m-01', strtotime($mes . '-01 +1 month')); $ls = [];
            if ($tipo === 'cnc') {
                $r0 = $pdo->query('SELECT dados FROM parcial_acumulado ORDER BY id DESC LIMIT 1')->fetchColumn(); $d0 = $r0 ? json_decode($r0, true) : null;
                $d = nc_mesclar_acum($d0 && ($d0['mes'] ?? '') === $mes ? $d0 : extr_acum_base($mes), $mes);
                foreach (($d['linhas'] ?? []) as $l) $ls[] = ['ade' => (string)$l[2], 'data' => (string)$l[0], 'loja' => (string)$l[3], 'quem' => (string)$l[4], 'produto' => (string)$l[6], 'valor' => (float)$l[8], 'origem' => ($l[7] ?? '') === NC_ORIGEM ? 'Novo Consig' : 'DNA'];
            } elseif ($tipo === 'seg') {
                $q = $pdo->prepare('SELECT * FROM nc_seguros WHERE digitado_em >= ? AND digitado_em < ? ORDER BY digitado_em DESC'); $q->execute([$mes . '-01', $fimM]);
                foreach ($q->fetchAll() as $r) $ls[] = ['ade' => (string)$r['proposta'], 'data' => substr((string)$r['digitado_em'], 0, 10), 'loja' => (string)$r['loja'], 'quem' => nc_quem($r['digitador_cpf']), 'produto' => (string)$r['produto'] . ' · ' . (string)$r['status'], 'valor' => null, 'origem' => 'Novo Consig'];
            } else {
                $q = $pdo->prepare('SELECT * FROM nc_consig WHERE produto = ? AND pago_em >= ? AND pago_em < ? ORDER BY pago_em DESC'); $q->execute([$tipo, $mes . '-01', $fimM]);
                foreach ($q->fetchAll() as $r) $ls[] = ['ade' => (string)$r['ade'], 'data' => substr((string)$r['pago_em'], 0, 10), 'loja' => nc_cod($r['loja']) . ' - ' . (string)$r['nome_loja'], 'quem' => nc_quem($r['digitador_cpf']), 'produto' => (string)$r['servico'], 'valor' => round((float)$r['valor'], 2), 'origem' => 'Novo Consig'];
            }
            $docs = []; $ades = array_column($ls, 'ade');
            foreach (array_chunk($ades, 400) as $ch) { $ph = implode(',', array_fill(0, count($ch), '?'));
                $q = $pdo->prepare("SELECT ade, COUNT(*) FROM nc_anexos WHERE ade IN ($ph) GROUP BY ade"); $q->execute($ch); foreach ($q->fetchAll(PDO::FETCH_NUM) as $r) $docs[(string)$r[0]] = (int)$r[1];
                $q = $pdo->prepare("SELECT ade FROM nc_anexos_buscas WHERE ade IN ($ph)"); $q->execute($ch); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $a) if (!isset($docs[(string)$a])) $docs[(string)$a] = 0; }
            foreach ($ls as &$l) $l['docs'] = $docs[$l['ade']] ?? null; unset($l);
            $tt = $pdo->query('SELECT COUNT(*), COUNT(DISTINCT ade), COALESCE(SUM(tamanho), 0) FROM nc_anexos')->fetch(PDO::FETCH_NUM);
            $bd = (int)$pdo->query('SELECT COUNT(*) FROM dna_base')->fetchColumn();
            $bdF = $bd ? (int)$pdo->query('SELECT COUNT(*) FROM dna_base d WHERE EXISTS (SELECT 1 FROM nc_anexos_buscas b WHERE b.ade = d.proposta)')->fetchColumn() : 0;
            enviar(['tipo' => $tipo, 'mes' => $mes, 'linhas' => $ls, 'guardados' => ['arquivos' => (int)$tt[0], 'propostas' => (int)$tt[1], 'bytes' => (int)$tt[2], 'base_total' => $bd, 'base_feitas' => $bdF]]);

        case 'anexosContagem':
            // quantos documentos cada proposta tem guardados (0 = conferida e sem documentos; ausente = ainda não baixada)
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Sem permissão.', 403);
            $ades = array_slice(array_values(array_unique(array_filter(array_map(function ($v) { return preg_replace('/\D/', '', (string)$v); }, (array)($req['ades'] ?? []))))), 0, 5000);
            $docs = []; $pdo = db();
            foreach (array_chunk($ades, 400) as $ch) { $ph = implode(',', array_fill(0, count($ch), '?'));
                $q = $pdo->prepare("SELECT ade, COUNT(*) FROM nc_anexos WHERE ade IN ($ph) GROUP BY ade"); $q->execute($ch); foreach ($q->fetchAll(PDO::FETCH_NUM) as $r) $docs[(string)$r[0]] = (int)$r[1];
                $q = $pdo->prepare("SELECT ade FROM nc_anexos_buscas WHERE ade IN ($ph)"); $q->execute($ch); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $a) if (!isset($docs[(string)$a])) $docs[(string)$a] = 0; }
            enviar((object)$docs);

        case 'ncAnexos':
            // documentos de uma proposta do Novo Consig (superintendente e Master)
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Sem permissão.', 403);
            $ade = preg_replace('/\D/', '', (string)($req['ade'] ?? ''));
            $q = db()->prepare('SELECT id, codigo, descricao, nome, mime, tamanho, criado_em FROM nc_anexos WHERE ade = ? ORDER BY CASE WHEN mime LIKE \'image/%\' THEN 0 ELSE 1 END, codigo'); $q->execute([$ade]);
            enviar(array_map(function ($a) { $a['id'] = (int)$a['id']; $a['tamanho'] = (int)$a['tamanho']; return $a; }, $q->fetchAll()));

        case 'abrirNcAnexo':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Sem permissão.', 403);
            $q = db()->prepare('SELECT * FROM nc_anexos WHERE id = ?'); $q->execute([(int)($req['id'] ?? 0)]); $a = $q->fetch();
            $caminho = $a ? __DIR__ . '/documentos/' . $a['arquivo'] : '';
            if (!$a || !preg_match('#^nc/\d{4}/\d{2}/[a-f0-9]{40}\.bin$#', $a['arquivo']) || !is_file($caminho)) falha('Documento não encontrado.', 404);
            db()->prepare('INSERT INTO nc_anexos_acessos (anexo_id, usuario_id, em) VALUES (?, ?, ?)')->execute([(int)$a['id'], $uid, agora()]);
            session_write_close();
            header('Content-Type: ' . $a['mime']);
            header('Content-Length: ' . filesize($caminho));
            header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode(($a['descricao'] ?: 'documento') . ' - ' . $a['ade']));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
            readfile($caminho);
            exit;

        case 'ncAlertas':
            enviar(nc_alertas_de($me, $perfis));

        case 'ncAlertaLido':
            $ids = array_filter(array_map('intval', is_array($req['ids'] ?? null) ? $req['ids'] : [$req['id'] ?? 0]));
            $pdo = db(); $ins = $pdo->prepare(eh_mysql() ? 'INSERT IGNORE INTO nc_alertas_lidos (alerta_id, perfil_id, lido_em) VALUES (?, ?, ?)' : 'INSERT OR IGNORE INTO nc_alertas_lidos (alerta_id, perfil_id, lido_em) VALUES (?, ?, ?)');
            foreach (array_slice($ids, 0, 500) as $i) $ins->execute([$i, $uid, agora()]);
            enviar(nc_alertas_de($me, $perfis));

        case 'ncDigitadores':
            // Novo Consig: os CPFs de quem digitou e o nome de cada um (para separar as lojas Joy) + a última busca
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $pdo = db(); $nomes = nc_nomes(); $out = [];
            foreach ($pdo->query('SELECT digitador_cpf AS cpf, COUNT(*) AS n, SUM(CASE WHEN cod_situacao = 2 THEN 1 ELSE 0 END) AS pagas, MAX(digitado_em) AS ult, MAX(loja) AS loja FROM nc_propostas WHERE digitador_cpf IS NOT NULL GROUP BY digitador_cpf')->fetchAll() as $r)
                $out[(string)$r['cpf']] = ['cpf' => (string)$r['cpf'], 'nome' => $nomes[(string)$r['cpf']] ?? '', 'n' => (int)$r['n'], 'pagas' => (int)$r['pagas'], 'ult' => $r['ult'], 'loja' => $r['loja']];
            foreach ($nomes as $c => $n) if (!isset($out[$c])) $out[$c] = ['cpf' => $c, 'nome' => $n, 'n' => 0, 'pagas' => 0, 'ult' => null, 'loja' => null];
            $ult = json_decode((string)$pdo->query("SELECT valor FROM sistema WHERE chave = 'nc_ultimo'")->fetchColumn(), true);
            $tot = $pdo->query('SELECT COUNT(*) AS n, SUM(CASE WHEN cod_situacao = 2 THEN 1 ELSE 0 END) AS pagas FROM nc_propostas')->fetch();
            enviar(['digitadores' => array_values($out), 'ultimo' => $ult ?: null, 'total' => (int)$tot['n'], 'pagas' => (int)$tot['pagas']]);

        case 'salvarNcDigitador':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master cadastram os digitadores.', 403);
            $cpf = preg_replace('/\D/', '', (string)($req['cpf'] ?? '')); if (strlen($cpf) !== 11) falha('CPF inválido.');
            $nome = mb_strtoupper(trim((string)texto($req['nome'] ?? '', 150)));
            db()->prepare('DELETE FROM nc_digitadores WHERE cpf = ?')->execute([$cpf]);
            if ($nome !== '') db()->prepare('INSERT INTO nc_digitadores (cpf, nome, origem, atualizado_em) VALUES (?, ?, ?, ?)')->execute([$cpf, $nome, 'manual', agora()]);
            enviar(['ok' => true]);

        case 'dnaBuscar':
            // Robô do DNA: o servidor entra no portal com o usuário do config.php e atualiza o Acumulado CNC
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master usam o robô do DNA.', 403);
            // usuário e senha digitados na hora (usados só nesta busca, não ficam guardados); sem eles, usa os do config.php
            $cfg = dna_config();
            $u = trim((string)($req['usuario'] ?? '')); $sn = (string)($req['senha'] ?? '');
            if ($u !== '' || $sn !== '') {
                if ($u === '' || $sn === '') falha('Informe o usuário e a senha do DNA.', 400);
                $cfg['usuario'] = corta_txt($u, 0, 100); $cfg['senha'] = corta_txt($sn, 0, 200);
            }
            if ($cfg['usuario'] === '' || $cfg['senha'] === '') falha('Informe o usuário e a senha do DNA.', 400);
            $trava = fopen(sys_get_temp_dir() . '/agenda_robo_dna.lock', 'c');
            if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) falha('O robô já está buscando no DNA. Aguarde um instante.', 409);
            @set_time_limit(180);
            $row = db()->query('SELECT dados FROM parcial_acumulado ORDER BY id DESC LIMIT 1')->fetch();
            $atual = $row ? json_decode($row['dados'], true) : null;
            $hoje = date('Y-m-d');
            $diaDig = (string)($req['dia'] ?? '');   // dia das Digitadas do dia (o Acumulado é sempre o mês atual até hoje)
            if ($diaDig === '') $diaDig = $hoje;
            if (!data_valida($diaDig) || $diaDig > $hoje) { flock($trava, LOCK_UN); falha('Escolha hoje ou um dia que já passou para as Digitadas do dia.'); }
            try { [$mesX, $iniX, $fimX] = extr_mes_pedido((string)($req['mes'] ?? '')); } catch (ErroAgenda $e) { flock($trava, LOCK_UN); throw $e; }   // 03/11/2026: dá para escolher o mês (ex.: outubro inteiro já em novembro)
            $novas = [];
            foreach (dna_periodos($fimX) as $p) $novas = array_merge($novas, dna_extrair($p[0], $p[1], $cfg));
            $res = acumulado_mesclar(extr_acum_base($mesX), $novas, $iniX, $fimX);
            if (!$res['linhas']) { flock($trava, LOCK_UN); falha('O DNA não devolveu nenhuma proposta paga em ' . substr($mesX, 5, 2) . '/' . substr($mesX, 0, 4) . '.', 404); }
            $onde = extr_gravar_acumulado(parcial_acumulado_valida($res), 'Robô DNA', $uid);
            // Digitadas do dia (não impede o Acumulado se der erro)
            $dig = null; $digErro = null;
            try {
                $d = digitadas_juntar([dna_extrair_digitadas($diaDig, $cfg), dna_extrair_digitadas($diaDig, $cfg, true)], $diaDig);
                if ($d['linhas']) { parcial_gravar('parcial_digitadas', parcial_digitadas_valida($d), 'Robô DNA', $uid); $dig = count($d['linhas']); }
                else $digErro = 'O DNA não devolveu propostas digitadas em ' . substr($diaDig, 8, 2) . '/' . substr($diaDig, 5, 2) . '.';
            } catch (ErroAgenda $e) { $digErro = $e->getMessage(); }
            try { esteira_atualizar(dna_extrair_digitadas(date('Y-m-d', strtotime('-30 days')), $cfg, false, $hoje)['linhas']); } catch (Throwable $e) { /* o acompanhamento não impede o resto */ }
            flock($trava, LOCK_UN);
            enviar(['mes' => $mesX, 'onde' => $onde, 'propostas' => count($res['linhas']), 'novas' => count($novas), 'total' => round(array_sum(array_column($res['linhas'], 8)), 2), 'digitadas' => $dig, 'digitadas_erro' => $digErro]);

        case 'gerarFavoritoDna':
            // favorito "Enviar para a Agenda": chave pessoal (só o resumo dela fica no banco); gerar de novo invalida a anterior
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master usam o favorito do DNA.', 403);
            $chave = bin2hex(random_bytes(32));
            $colTok = coluna_favorito((string)($req['tipo'] ?? ''));   // cada favorito tem a sua chave
            db()->prepare("UPDATE perfis SET $colTok = ? WHERE id = ?")->execute([hash('sha256', $chave), $uid]);
            enviar(['chave' => $chave]);

        case 'revogarFavoritoDna':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Sem permissão.', 403);
            db()->prepare('UPDATE perfis SET token_dna = NULL, token_dna_dig = NULL, token_dna_auto = NULL, token_dna_ant = NULL, token_dna_base = NULL, token_dna_nc = NULL, token_dna_doc = NULL WHERE id = ?')->execute([$uid]);
            enviar(['ok' => true]);

        case 'salvarDigitadas':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master enviam a extração.', 403);
            parcial_gravar('parcial_digitadas', parcial_digitadas_valida($req['dados'] ?? null), texto($req['arquivo'] ?? null, 150), $uid);
            enviar(['ok' => true]);

        case 'salvarParcialMagico':
            // "Enviar parcial para o time" da aba Dados › Número mágico: publica o retrato na aba Parcial › Número Mágico
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master publicam o Número Mágico.', 403);
            parcial_gravar('parcial_magico', parcial_magico_valida($req['dados'] ?? null), texto($req['arquivo'] ?? null, 150), $uid);
            enviar(['ok' => true]);

        case 'parcialMagico':
            // mesma regra do Desafio do dia: superintendente, coordenador e Master veem tudo; os demais só a regional deles (filtrado aqui)
            $row = db()->query('SELECT * FROM parcial_magico ORDER BY id DESC LIMIT 1')->fetch();
            if (!$row) enviar(null);
            $d = json_decode($row['dados'], true);
            $todas = ve_todas_regionais($me);
            $t = $d['total'];   // referência das cores: % de projeção da empresa (projeção ÷ desafio da linha Total)
            $base = ['atualizado_em' => str_replace(' ', 'T', (string)$row['criado_em']), 'arquivo' => $todas ? $row['arquivo'] : null,
                'mes' => $d['mes'], 'du' => $d['du'], 'dp' => $d['dp'], 'falta' => $d['falta'], 'fonte' => $d['fonte'] ?? '',
                'proj_empresa' => !empty($t[7]) && $t[10] !== null ? $t[10] / $t[7] : null, 'atg_empresa' => $t[9] ?? null];
            if ($todas) enviar($base + ['todas' => true, 'regional' => null, 'coord' => $d['coord'], 'lojas' => $d['lojas'], 'total' => $t, 'feras' => $d['feras']]);
            $cod = minha_regional_codigo($me, $perfis);
            $da = function ($l) use ($cod) { return $cod !== null && strtoupper(trim((string)$l[0])) === $cod; };
            enviar($base + ['todas' => false, 'regional' => $cod, 'coord' => array_values(array_filter($d['coord'], $da)), 'lojas' => array_values(array_filter($d['lojas'], $da)), 'feras' => array_values(array_filter($d['feras'], $da))]);

        case 'salvarNumeroMagico':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master enviam o planejamento.', 403);
            $novo = is_array($req['dados'] ?? null) ? $req['dados'] : null;
            // os valores digitados à mão continuam quando chega um planejamento novo do mesmo mês
            $ant = db()->query('SELECT dados FROM parcial_nm ORDER BY id DESC LIMIT 1')->fetchColumn();
            $ant = $ant ? json_decode($ant, true) : null;
            if ($novo && $ant && ($ant['mes'] ?? '') === ($novo['mes'] ?? '') && !empty($ant['manuais'])) $novo['manuais'] = $ant['manuais'];
            if ($novo && $ant && ($ant['mes'] ?? '') === ($novo['mes'] ?? '') && !empty($ant['manuais_loja'])) $novo['manuais_loja'] = $ant['manuais_loja'];
            if ($novo && $ant && isset($ant['ocultas'])) $novo['ocultas'] = $ant['ocultas'];   // quem foi tirado da visão Feras continua fora
            parcial_gravar('parcial_nm', parcial_nm_valida($novo), texto($req['arquivo'] ?? null, 150), $uid);
            enviar(['ok' => true]);

        /* ---------------- Reconquista (por enquanto só superintendente e Master) ---------------- */
        case 'campanhas':
            $pdo = db(); $gestor = camp_gestor($me);
            $rows = $pdo->query('SELECT * FROM campanhas WHERE removido_em IS NULL ORDER BY fim DESC, id DESC LIMIT 300')->fetchAll();
            $s = $pdo->prepare('SELECT campanha_id, versao FROM campanhas_lidas WHERE perfil_id = ?'); $s->execute([$uid]);
            $minhas = []; foreach ($s->fetchAll() as $l) $minhas[(int)$l['campanha_id']] = (int)$l['versao'];
            $lidasPor = [];
            if ($gestor) foreach ($pdo->query('SELECT campanha_id, perfil_id, versao FROM campanhas_lidas')->fetchAll() as $l) $lidasPor[(int)$l['campanha_id']][(int)$l['perfil_id']] = (int)$l['versao'];
            $out = [];
            foreach ($rows as $c) {
                if (!camp_ve($me, $c, $perfis)) continue;
                $x = camp_publica($c) + ['lida' => ($minhas[(int)$c['id']] ?? 0) >= (int)$c['versao']];
                if ($gestor) {
                    $alvo = camp_alvo($c, $perfis); $lid = 0;
                    foreach ($alvo as $p) if (($lidasPor[(int)$c['id']][(int)$p['id']] ?? 0) >= (int)$c['versao']) $lid++;
                    $x['leitura'] = ['alvo' => count($alvo), 'lidos' => $lid];
                }
                $out[] = $x;
            }
            $regs = [];
            if ($gestor) { foreach ($perfis as $p) if ($p['nivel'] === 'regional' && $p['codigo'] && !empty($p['ativo'])) $regs[] = strtoupper(trim($p['codigo'])); $regs = array_values(array_unique($regs)); sort($regs); }
            enviar(['itens' => $out, 'gestor' => $gestor, 'regionais' => $regs, 'max' => CAMP_ARQ_MAX]);

        case 'campanhaLeitura':
            // quem leu e quem falta, por loja (só quem cuida das campanhas)
            if (!camp_gestor($me)) falha('Só a Coordenadora da Qualidade, o superintendente e o Master veem quem leu.', 403);
            $c = camp_buscar($req['id'] ?? 0);
            if (!$c || $c['removido_em'] !== null) falha('Campanha não encontrada.', 404);
            $s = db()->prepare('SELECT perfil_id, versao, lido_em FROM campanhas_lidas WHERE campanha_id = ?'); $s->execute([(int)$c['id']]);
            $lid = []; foreach ($s->fetchAll() as $l) if ((int)$l['versao'] >= (int)$c['versao']) $lid[(int)$l['perfil_id']] = str_replace(' ', 'T', (string)$l['lido_em']);
            $nomesLoja = []; foreach (db()->query('SELECT id, nome FROM lojas')->fetchAll() as $l) $nomesLoja[(int)$l['id']] = $l['nome'];
            $regs = camp_regionais($perfis); $grupos = [];
            foreach (camp_alvo($c, $perfis) as $p) {
                $ehReg = $p['nivel'] === 'regional';
                $lj = $ehReg ? null : loja_de($p['id'], $perfis); $k = $ehReg ? 'reg' : ($lj ? (string)$lj : 'sem');
                if (!isset($grupos[$k])) $grupos[$k] = ['loja' => $ehReg ? 'Regionais' : ($lj ? ($nomesLoja[$lj] ?? 'Loja ' . $lj) : 'Sem loja definida'), 'regional' => $ehReg ? null : ($regs[(int)$p['id']] ?? null), 'leram' => [], 'faltam' => []];
                if (isset($lid[(int)$p['id']])) $grupos[$k]['leram'][] = ['nome' => $p['nome'], 'em' => $lid[(int)$p['id']]]; else $grupos[$k]['faltam'][] = $p['nome'];
            }
            $grupos = array_values($grupos);
            usort($grupos, function ($a, $b) { return [(string)$a['regional'], $a['loja']] <=> [(string)$b['regional'], $b['loja']]; });
            enviar(['lojas' => $grupos]);

        case 'lerCampanha':
            // "Li e entendi"
            $c = camp_buscar($req['id'] ?? 0);
            if (!$c || !camp_ve($me, $c, $perfis)) falha('Campanha não encontrada.', 404);
            $pdo = db();
            $s = $pdo->prepare('SELECT id FROM campanhas_lidas WHERE campanha_id = ? AND perfil_id = ?'); $s->execute([(int)$c['id'], $uid]); $ja = $s->fetchColumn();
            if ($ja) $pdo->prepare('UPDATE campanhas_lidas SET versao = ?, lido_em = ? WHERE id = ?')->execute([(int)$c['versao'], agora(), (int)$ja]);
            else $pdo->prepare('INSERT INTO campanhas_lidas (campanha_id, perfil_id, versao, lido_em) VALUES (?, ?, ?, ?)')->execute([(int)$c['id'], $uid, (int)$c['versao'], agora()]);
            enviar(['ok' => true]);

        case 'salvarCampanha':
            // criar ou editar (vem como formulário com arquivos: "dados" em JSON, "imagem" e "anexo")
            if (!camp_gestor($me)) falha('Só a Coordenadora da Qualidade, o superintendente e o Master cuidam das campanhas.', 403);
            $d = json_decode((string)($req['dados'] ?? ''), true); if (!is_array($d)) $d = [];
            $id = (int)($d['id'] ?? 0); $antes = $id ? camp_buscar($id) : null;
            if ($id && (!$antes || $antes['removido_em'] !== null)) falha('Campanha não encontrada.', 404);
            $titulo = texto($d['titulo'] ?? null, 120); if (!$titulo) falha('Informe o título.');
            $resumo = texto($d['resumo'] ?? null, 200); if (!$resumo) falha('Escreva o resumo que aparece no cartão.');
            $textoC = texto($d['texto'] ?? null, 8000);
            $ini = (string)($d['inicio'] ?? ''); $fimC = (string)($d['fim'] ?? '');
            if (!data_valida($ini) || !data_valida($fimC)) falha('Informe as datas de início e fim.');
            if ($fimC < $ini) falha('A data de fim precisa ser depois do início.');
            $pub = ($d['publico'] ?? '') === 'regional' ? 'regional' : 'todos';
            $reg = $pub === 'regional' ? strtoupper(trim((string)($d['regional'] ?? ''))) : null;
            if ($pub === 'regional' && !preg_match('/^[A-Z0-9 _-]{1,20}$/', (string)$reg)) falha('Escolha a regional.');
            $niv = array_values(array_intersect(CAMP_ALVO_NIVEIS, is_array($d['niveis'] ?? null) ? $d['niveis'] : []));
            if (is_array($d['niveis'] ?? null) && !$niv) falha('Escolha pelo menos uma hierarquia.');
            $niv = count($niv) === count(CAMP_ALVO_NIVEIS) ? null : implode(',', $niv);   // todas = vazio
            $fix = !empty($d['fixada']) ? 1 : 0;
            $img = !empty($_FILES['imagem']) && ($_FILES['imagem']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? camp_guardar_arquivo($_FILES['imagem'], ['image/jpeg', 'image/png', 'image/webp']) : null;
            if (!$img && !($antes['img_arquivo'] ?? null)) falha('Escolha a imagem da campanha.');
            $pdf = !empty($_FILES['anexo']) && ($_FILES['anexo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? camp_guardar_arquivo($_FILES['anexo'], ['application/pdf']) : null;
            $tirarPdf = !empty($d['tirar_pdf']);
            $t = agora(); $pdo = db();
            if ($antes) {
                $versao = (int)$antes['versao'] + (!empty($d['pedir_de_novo']) ? 1 : 0);
                $pdo->prepare('UPDATE campanhas SET titulo = ?, resumo = ?, texto = ?, inicio = ?, fim = ?, publico = ?, regional = ?, niveis = ?, fixada = ?, img_arquivo = ?, img_mime = ?, img_w = ?, img_h = ?, pdf_arquivo = ?, pdf_nome = ?, pdf_tam = ?, versao = ?, atualizado_por = ?, atualizado_em = ? WHERE id = ?')
                    ->execute([$titulo, $resumo, $textoC, $ini, $fimC, $pub, $reg, $niv, $fix,
                        $img ? $img['arquivo'] : $antes['img_arquivo'], $img ? $img['mime'] : $antes['img_mime'], $img ? $img['w'] : $antes['img_w'], $img ? $img['h'] : $antes['img_h'],
                        $pdf ? $pdf['arquivo'] : ($tirarPdf ? null : $antes['pdf_arquivo']), $pdf ? $pdf['nome'] : ($tirarPdf ? null : $antes['pdf_nome']), $pdf ? $pdf['tam'] : ($tirarPdf ? null : $antes['pdf_tam']),
                        $versao, $uid, $t, $id]);
            } else {
                $pdo->prepare('INSERT INTO campanhas (titulo, resumo, texto, inicio, fim, publico, regional, niveis, fixada, img_arquivo, img_mime, img_w, img_h, pdf_arquivo, pdf_nome, pdf_tam, versao, criado_por, criado_em, atualizado_por, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)')
                    ->execute([$titulo, $resumo, $textoC, $ini, $fimC, $pub, $reg, $niv, $fix, $img['arquivo'], $img['mime'], $img['w'], $img['h'], $pdf['arquivo'] ?? null, $pdf['nome'] ?? null, $pdf['tam'] ?? null, $uid, $t, $uid, $t]);
                $id = (int)$pdo->lastInsertId();
            }
            enviar(camp_publica(camp_buscar($id)));

        case 'excluirCampanha':
            // sai do ar para todos (fica guardada no banco, com quem excluiu)
            if (!camp_gestor($me)) falha('Só a Coordenadora da Qualidade, o superintendente e o Master cuidam das campanhas.', 403);
            db()->prepare('UPDATE campanhas SET removido_por = ?, removido_em = ?, atualizado_em = ? WHERE id = ? AND removido_em IS NULL')->execute([$uid, agora(), agora(), (int)($req['id'] ?? 0)]);
            enviar(['ok' => true]);

        case 'arquivoCampanha':
            // a imagem (tipo "img") ou o PDF (tipo "pdf") da campanha
            $c = camp_buscar($req['id'] ?? 0);
            if (!$c || !camp_ve($me, $c, $perfis)) falha('Campanha não encontrada.', 404);
            $pdfQ = ($req['tipo'] ?? '') === 'pdf';
            $arq = $pdfQ ? $c['pdf_arquivo'] : $c['img_arquivo'];
            $caminho = ind_pasta() . '/' . $arq;
            if (!$arq || !preg_match('#^campanhas/\d{4}/\d{2}/[a-f0-9]{40}\.bin$#', $arq) || !is_file($caminho)) falha('O arquivo não está no servidor.', 404);
            session_write_close();
            header('Content-Type: ' . ($pdfQ ? 'application/pdf' : $c['img_mime']));
            header('Content-Length: ' . filesize($caminho));
            header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($pdfQ ? $c['pdf_nome'] : 'campanha'));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=86400');
            readfile($caminho);
            exit;

        case 'aoVivo':
            // consulta levíssima para a atualização ao vivo (Parcial e Indicação): a cada 2 s com a aba na tela, a cada 15 s em segundo plano
            session_write_close();   // não segura a sessão: outras abas da mesma pessoa não esperam
            $pdo = db(); $p = [];
            foreach (['mix', 'desafio', 'cnc', 'magico', 'baldes'] as $t) { try { $p[$t] = (string)$pdo->query("SELECT MAX(id) FROM parcial_$t")->fetchColumn(); } catch (Throwable $e) { $p[$t] = ''; } }
            $i = null; $novas = null;
            if (ind_envia($me) || ind_atende($me) || ind_gestor_loja($me)) { $i = ind_versao(); if (ind_atende($me)) $novas = (int)$pdo->query("SELECT COUNT(*) FROM calc_indicacoes WHERE status = 'nova'")->fetchColumn(); }
            try { $cp = implode('|', array_map('strval', (array)$pdo->query('SELECT COUNT(*), MAX(atualizado_em) FROM campanhas')->fetch(PDO::FETCH_NUM))); } catch (Throwable $e) { $cp = ''; }   // Campanhas: nova, editada ou excluída
            try { $pc = implode('|', array_map('strval', (array)$pdo->query('SELECT COUNT(*), MAX(id) FROM parcial_calc')->fetch(PDO::FETCH_NUM))); } catch (Throwable $e) { $pc = ''; }   // Parcial › Calculadora: um envio novo ou removido
            $ix = __DIR__ . '/index.html'; $v = is_file($ix) ? substr(md5(filemtime($ix) . '|' . filesize($ix)), 0, 12) : '';   // versão do site: muda quando uma atualização troca o index.html
            enviar(['p' => $p, 'i' => $i, 'novas' => $novas, 'cp' => $cp, 'pc' => $pc, 'v' => $v]);

        case 'indicacoesVersao':
            // consulta leve, chamada a cada 2 segundos com a aba aberta: só diz se mudou alguma coisa
            if (!ind_envia($me) && !ind_atende($me) && !ind_gestor_loja($me)) falha('Sem acesso à Indicação.', 403);
            enviar(['v' => ind_versao()]);

        case 'finFechamento':
            // Financeiro › Fechamento mensal: o mês pedido (sem mês: o mais recente) e o resumo de todos os meses (para a evolução e a comparação)
            if (!fin_pode($me)) falha('Só o Financeiro, o superintendente e o Master veem o Financeiro.', 403);
            $pdo = db(); $hist = []; $meses = [];
            foreach ($pdo->query('SELECT mes, dados FROM fin_fechamentos ORDER BY mes')->fetchAll() as $r) { $d = json_decode($r['dados'], true); $meses[] = $r['mes']; $hist[] = ['mes' => $r['mes'], 'totais' => $d['totais'] ?? []]; }
            if (!$meses) enviar(['meses' => [], 'hist' => [], 'mes' => null, 'dados' => null, 'pode_excluir' => fin_pode($me)]);
            $mes = in_array((string)($req['mes'] ?? ''), $meses, true) ? (string)$req['mes'] : end($meses);
            $s = $pdo->prepare('SELECT * FROM fin_fechamentos WHERE mes = ?'); $s->execute([$mes]); $r = $s->fetch();
            enviar(['meses' => array_reverse($meses), 'hist' => $hist, 'mes' => $mes, 'dados' => json_decode($r['dados'], true), 'arquivo' => $r['arquivo'], 'criado_em' => str_replace(' ', 'T', (string)$r['criado_em']),
                'criado_por' => $r['criado_por'] ? nome_pessoa($r['criado_por']) : null, 'pode_excluir' => fin_pode($me)]);

        case 'finSalvarFechamento':
            // a planilha é lida no navegador; aqui só confere o formato e guarda (um por mês: enviar de novo substitui)
            if (!fin_pode($me)) falha('Só o Financeiro, o superintendente e o Master enviam o fechamento.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês de referência inválido.');
            $d = $req['dados'] ?? null;
            if (!is_array($d) || empty($d['unidades']) || empty($d['linhas']) || !is_array($d['unidades']) || !is_array($d['linhas'])) falha('O fechamento veio sem as unidades ou os lançamentos da aba RESUMO.');
            if (count($d['unidades']) > 200 || count($d['linhas']) > 400) falha('Fechamento grande demais: confira se é a planilha certa.');
            $d['mes'] = $mes;
            $json = json_encode($d, JSON_UNESCAPED_UNICODE); if (strlen($json) > 4 * 1024 * 1024) falha('Fechamento grande demais (mais de 4 MB).');
            $pdo = db(); $pdo->prepare('DELETE FROM fin_fechamentos WHERE mes = ?')->execute([$mes]);
            $pdo->prepare('INSERT INTO fin_fechamentos (mes, dados, arquivo, criado_em, criado_por) VALUES (?, ?, ?, ?, ?)')->execute([$mes, $json, texto($req['arquivo'] ?? null, 150), agora(), $uid]);
            enviar(['ok' => true, 'mes' => $mes]);

        case 'finExcluirFechamento':
            if (!fin_pode($me)) falha('Sem acesso ao Financeiro.', 403);
            $mes = (string)($req['mes'] ?? ''); db()->prepare('DELETE FROM fin_fechamentos WHERE mes = ?')->execute([$mes]);
            enviar(['ok' => true]);

        case 'indFinalizados':
            // Indicação › Finalizados (30/10/2026): o histórico dos tickets finalizados, pela hierarquia:
            // coordenação (coordenador de consignado, superintendente e Master) e coordenadora da qualidade: todos; regional: as lojas da regional;
            // supervisor: a loja dele; Fera Consignado: os que ele atendeu; fera / estagiário: os que ele enviou (cada um vê também os que enviou)
            if (!ind_envia($me) && !ind_atende($me) && !ind_gestor_loja($me) && $me['nivel'] !== 'qualidade') falha('Sem acesso à Indicação.', 403);
            $de = data_valida((string)($req['de'] ?? '')) ? (string)$req['de'] : date('Y-m-d', strtotime('-29 days'));
            $ate = data_valida((string)($req['ate'] ?? '')) ? (string)$req['ate'] : date('Y-m-d');
            if ($de > $ate) falha('A data "De" precisa ser antes da data "Até".');
            $w = ["status IN ('concluida', 'sem_sucesso', 'cancelada')", 'COALESCE(finalizado_em, atualizado_em) >= ?', 'COALESCE(finalizado_em, atualizado_em) < ?'];
            $par = [$de . ' 00:00:00', date('Y-m-d', strtotime($ate . ' +1 day')) . ' 00:00:00'];
            $tudo = ind_chefe($me) || $me['nivel'] === 'qualidade';
            if (!$tudo) {
                if ($me['nivel'] === 'fera_consig') { $w[] = '(responsavel_id = ? OR de_id = ?)'; $par[] = $uid; $par[] = $uid; }
                elseif (ind_gestor_loja($me)) { $lj = fdna_lojas($me, $perfis) ?: [];
                    $w[] = '(de_id = ?' . ($lj ? ' OR loja_id IN (' . implode(',', array_map('intval', $lj)) . ')' : '') . ')'; $par[] = $uid; }
                else { $w[] = 'de_id = ?'; $par[] = $uid; }
            }
            $s = db()->prepare('SELECT * FROM calc_indicacoes WHERE ' . implode(' AND ', $w) . ' ORDER BY COALESCE(finalizado_em, atualizado_em) DESC, id DESC LIMIT 3000'); $s->execute($par);
            $itens = array_map('ind_publica', $s->fetchAll());
            $ids = array_column($itens, 'id'); $cts = [];
            if ($ids) { $q = db()->query('SELECT indicacao_id, COUNT(*) n, SUM(CASE WHEN status = \'pago\' THEN 1 ELSE 0 END) p FROM calc_contratos WHERE indicacao_id IN (' . implode(',', array_map('intval', $ids)) . ') GROUP BY indicacao_id');
                foreach ($q->fetchAll() as $c) $cts[(int)$c['indicacao_id']] = [(int)$c['n'], (int)$c['p']]; }
            // a última devolutiva (a da finalização) de cada um
            $ult = [];
            if ($ids) foreach (db()->query("SELECT indicacao_id, texto FROM calc_ind_eventos WHERE tipo = 'status' AND status_para IN ('concluida', 'sem_sucesso', 'cancelada') AND indicacao_id IN (" . implode(',', array_map('intval', $ids)) . ') ORDER BY id')->fetchAll() as $e) $ult[(int)$e['indicacao_id']] = mb_substr((string)$e['texto'], 0, 400);
            foreach ($itens as &$it) { $it['contratos'] = $cts[$it['id']][0] ?? 0; $it['pagos'] = $cts[$it['id']][1] ?? 0; $it['devolutiva'] = $ult[$it['id']] ?? null; $it['finalizado_em'] = $it['finalizado_em'] ?? $it['atualizado_em']; }
            unset($it);
            enviar(['de' => $de, 'ate' => $ate, 'itens' => $itens, 'motivos' => IND_MOTIVOS, 'tudo' => $tudo]);

        case 'indRelatorio':
            // Calculadora › Relatório de indicações (29/10/2026): quanto foi indicado no período, por regional, loja e pessoa, e como andou o atendimento.
            // Gestão: coordenador de consignado, coordenadora da qualidade, superintendente e Master veem tudo; regional e supervisor, as lojas deles (quando a Indicação for liberada)
            if (!ind_rel_pode($me)) falha('Sem acesso ao relatório de indicações.', 403);
            $de = data_valida((string)($req['de'] ?? '')) ? (string)$req['de'] : date('Y-m-d');
            $ate = data_valida((string)($req['ate'] ?? '')) ? (string)$req['ate'] : $de;
            if ($de > $ate) falha('A data "De" precisa ser antes da data "Até".');
            $pdo = db(); $lj = fdna_lojas($me, $perfis);
            $noEscopo = function ($loja) use ($lj) { return $lj === null || ($loja !== null && in_array((int)$loja, $lj, true)); };
            $s = $pdo->prepare('SELECT id, de_id, loja_id, status, aguardando, criado_em, pego_em, responsavel_id, atualizado_em, produto FROM calc_indicacoes WHERE criado_em >= ? AND criado_em < ? ORDER BY id');
            $s->execute([$de . ' 00:00:00', date('Y-m-d', strtotime($ate . ' +1 day')) . ' 00:00:00']);
            $inds = array_values(array_filter($s->fetchAll(), function ($x) use ($noEscopo) { return $noEscopo($x['loja_id']); }));
            $ids = array_map(function ($x) { return (int)$x['id']; }, $inds);
            $fim = []; $cts = [];
            if ($ids) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $s = $pdo->prepare("SELECT indicacao_id, MAX(em) em FROM calc_ind_eventos WHERE tipo = 'status' AND status_para IN ('concluida', 'sem_sucesso', 'cancelada') AND indicacao_id IN ($ph) GROUP BY indicacao_id"); $s->execute($ids);
                foreach ($s->fetchAll() as $r) $fim[(int)$r['indicacao_id']] = $r['em'];
                $s = $pdo->prepare("SELECT indicacao_id, status, valor_calc FROM calc_contratos WHERE indicacao_id IN ($ph)"); $s->execute($ids);
                foreach ($s->fetchAll() as $c) { $k = (int)$c['indicacao_id']; $cts[$k] = $cts[$k] ?? [0, 0, 0.0]; $cts[$k][0]++; if ($c['status'] === 'pago') { $cts[$k][1]++; $cts[$k][2] += (float)$c['valor_calc']; } }
            }
            $out = [];
            foreach ($inds as $x) { $k = (int)$x['id']; $c = $cts[$k] ?? [0, 0, 0.0];
                $out[] = ['id' => $k, 'produto' => $x['produto'] ?? null, 'de_id' => (string)$x['de_id'], 'de_nome' => nome_pessoa($x['de_id']), 'loja_id' => $x['loja_id'] === null ? null : (string)$x['loja_id'], 'status' => $x['status'], 'aguardando' => (int)$x['aguardando'],
                    'criado_em' => $x['criado_em'], 'pego_em' => $x['pego_em'], 'fim_em' => $fim[$k] ?? null, 'responsavel_id' => $x['responsavel_id'] === null ? null : (string)$x['responsavel_id'], 'responsavel_nome' => $x['responsavel_id'] ? nome_pessoa($x['responsavel_id']) : null,
                    'contratos' => $c[0], 'pagos' => $c[1], 'valor_pago' => round($c[2], 2)]; }
            // situação de agora (qualquer data): a fila e os em atendimento, na mesma visão
            $agora = ['fila' => 0, 'atendimento' => 0, 'aguardando' => 0];
            foreach ($pdo->query("SELECT loja_id, status, aguardando FROM calc_indicacoes WHERE status IN ('nova', 'atendimento')")->fetchAll() as $x) {
                if (!$noEscopo($x['loja_id'])) continue; if ($x['status'] === 'nova') $agora['fila']++; else { $agora['atendimento']++; if ((int)$x['aguardando']) $agora['aguardando']++; } }
            $lojas = []; foreach ($pdo->query('SELECT id, nome, codigo, regional_id FROM lojas')->fetchAll() as $l) if ($noEscopo($l['id'])) $lojas[] = ['id' => (string)$l['id'], 'nome' => $l['nome'], 'codigo' => $l['codigo'], 'regional_id' => $l['regional_id'] === null ? null : (string)$l['regional_id'], 'regional' => $l['regional_id'] ? nome_pessoa($l['regional_id']) : null];
            enviar(['de' => $de, 'ate' => $ate, 'indicacoes' => $out, 'agora' => $agora, 'lojas' => $lojas, 'tudo' => $lj === null]);

        case 'indicacoes':
            if (!ind_envia($me) && !ind_atende($me) && !ind_gestor_loja($me)) falha('Sem acesso à Indicação.', 403);
            $pdo = db(); $veLojas = false;
            // quem atende vê a fila inteira (as novas e as dos últimos 60 dias); quem envia vê só as que enviou;
            // supervisor e regional veem também as das lojas deles (só acompanham), das abertas e dos últimos 60 dias
            if (ind_atende($me) && $me['nivel'] === 'fera_consig') { $s = $pdo->prepare("SELECT * FROM calc_indicacoes WHERE status IN ('nova', 'atendimento') OR ((responsavel_id = ? OR de_id = ?) AND atualizado_em >= ?) ORDER BY id DESC LIMIT 2000"); $s->execute([$uid, $uid, date('Y-m-d', strtotime('-60 days'))]); }   // finalizados: só os dele (30/10/2026)
            elseif (ind_atende($me)) { $s = $pdo->prepare("SELECT * FROM calc_indicacoes WHERE status IN ('nova', 'atendimento') OR atualizado_em >= ? ORDER BY id DESC LIMIT 2000"); $s->execute([date('Y-m-d', strtotime('-60 days'))]); }
            elseif (ind_gestor_loja($me) && ($lj = fdna_lojas($me, $perfis))) {
                $veLojas = true;
                $s = $pdo->prepare('SELECT * FROM calc_indicacoes WHERE de_id = ? OR (loja_id IN (' . implode(',', array_map('intval', $lj)) . ") AND (status IN ('nova', 'atendimento') OR atualizado_em >= ?)) ORDER BY id DESC LIMIT 2000");
                $s->execute([$uid, date('Y-m-d', strtotime('-60 days'))]);
            }
            else { $s = $pdo->prepare('SELECT * FROM calc_indicacoes WHERE de_id = ? ORDER BY id DESC LIMIT 500'); $s->execute([$uid]); }
            $itens = array_map('ind_publica', $s->fetchAll());
            $docs = []; foreach ($pdo->query('SELECT indicacao_id, COUNT(*) n FROM calc_ind_arquivos WHERE removido_em IS NULL GROUP BY indicacao_id')->fetchAll() as $q) $docs[(int)$q['indicacao_id']] = (int)$q['n'];
            // ticket: quantas novidades de outras pessoas desde a última vez que eu abri, e a última devolutiva
            $ids = array_column($itens, 'id'); $novas = []; $ult = [];
            if ($ids) {
                $ph = implode(',', array_map('intval', $ids));
                $lid = []; $q = $pdo->prepare("SELECT indicacao_id, visto_em FROM calc_ind_lidas WHERE usuario_id = ? AND indicacao_id IN ($ph)"); $q->execute([$uid]); foreach ($q->fetchAll() as $l) $lid[(int)$l['indicacao_id']] = $l['visto_em'];
                // novidades (e o aviso) só para quem está no ticket: quem enviou e quem está atendendo (30/10/2026: os outros Fera Consignado não são avisados)
                $meu = []; foreach ($itens as $t) if ((int)$t['de_id'] === $uid || (int)($t['responsavel_id'] ?? 0) === $uid) $meu[(int)$t['id']] = true;
                foreach ($pdo->query("SELECT id, indicacao_id, autor_id, tipo, texto, em FROM calc_ind_eventos WHERE indicacao_id IN ($ph) ORDER BY id")->fetchAll() as $e) {
                    $i = (int)$e['indicacao_id'];
                    if (isset($meu[$i]) && (int)$e['autor_id'] !== $uid && $e['tipo'] !== 'enviou' && (!isset($lid[$i]) || $e['em'] > $lid[$i])) $novas[$i] = ($novas[$i] ?? 0) + 1;
                    if ($e['texto'] && $e['tipo'] !== 'enviou') $ult[$i] = ['texto' => mb_substr($e['texto'], 0, 300), 'autor' => nome_pessoa($e['autor_id']), 'em' => str_replace(' ', 'T', (string)$e['em']), 'tipo' => $e['tipo']];
                }
            }
            // valor dos contratos da Calculadora ligados ao ticket (esteira, 04/11/2026)
            $vals = []; try { foreach ($pdo->query('SELECT indicacao_id, SUM(valor_calc) v FROM calc_contratos WHERE indicacao_id IS NOT NULL GROUP BY indicacao_id')->fetchAll() as $q) $vals[(int)$q['indicacao_id']] = round((float)$q['v'], 2); } catch (Throwable $e) { }
            foreach ($itens as &$it) { $it['valor'] = $vals[$it['id']] ?? 0; $it['docs'] = $docs[$it['id']] ?? 0; $it['novas_msgs'] = $novas[$it['id']] ?? 0; $it['ultima'] = $ult[$it['id']] ?? null; }
            unset($it);
            enviar(['v' => ind_versao(), 'envia' => ind_envia($me), 'atende' => ind_atende($me), 've_lojas' => $veLojas, 'liberado' => INDICACAO_LIBERADO, 'itens' => $itens]);

        case 'enviarArquivoIndicacao':
            // um documento por vez (o site manda um atrás do outro)
            $id = (int)($req['id'] ?? 0);
            $s = db()->prepare('SELECT * FROM calc_indicacoes WHERE id = ?'); $s->execute([$id]); $x = $s->fetch();
            if (!$x || !ind_pode_ver($me, $x)) falha('Indicação não encontrada.', 404);
            $f = $_FILES['arquivo'] ?? null;
            if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
                falha(in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Arquivo maior que 2 MB.' : 'O arquivo não chegou ao servidor. Tente de novo.');
            }
            if ((int)$f['size'] > IND_ARQ_MAX) falha('Arquivo maior que 2 MB. Diminua o arquivo (ou envie uma foto) e tente de novo.');
            if ((int)$f['size'] <= 0) falha('Arquivo vazio.');
            $mime = ind_mime($f['tmp_name']);
            if (!$mime) falha('Tipo de arquivo não aceito. Envie PDF, JPG, PNG ou WEBP.');
            $s = db()->prepare('SELECT COUNT(*) FROM calc_ind_arquivos WHERE indicacao_id = ? AND removido_em IS NULL'); $s->execute([$id]);
            if ((int)$s->fetchColumn() >= IND_ARQ_POR_INDICACAO) falha('Esta indicação já tem ' . IND_ARQ_POR_INDICACAO . ' documentos (o máximo).');
            $sha = hash_file('sha256', $f['tmp_name']);
            $s = db()->prepare('SELECT 1 FROM calc_ind_arquivos WHERE indicacao_id = ? AND sha256 = ? AND removido_em IS NULL'); $s->execute([$id, $sha]);
            if ($s->fetchColumn()) falha('Este documento já foi enviado nesta indicação.');
            $nomeArq = bin2hex(random_bytes(20)) . '.bin';   // nome aleatório, sem a extensão original
            $sub = date('Y/m'); $pasta = ind_pasta() . '/' . $sub;
            if (!is_dir($pasta) && !@mkdir($pasta, 0750, true)) falha('Não foi possível guardar o documento no servidor.', 500);
            if (!@move_uploaded_file($f['tmp_name'], $pasta . '/' . $nomeArq)) falha('Não foi possível guardar o documento no servidor.', 500);
            $nome = texto(preg_replace('/[\x00-\x1F\\\\\/:*?"<>|]+/u', '_', (string)($f['name'] ?? 'documento')), 200) ?: 'documento';
            $tipoDoc = in_array($req['tipo_doc'] ?? '', IND_TIPOS_DOC, true) ? $req['tipo_doc'] : null;
            db()->prepare('INSERT INTO calc_ind_arquivos (indicacao_id, nome, tipo_doc, mime, tamanho, arquivo, sha256, enviado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$id, $nome, $tipoDoc, $mime, (int)$f['size'], $sub . '/' . $nomeArq, $sha, $uid, agora()]);
            $aid = (int)db()->lastInsertId();
            db()->prepare('INSERT INTO calc_ind_acessos (arquivo_id, usuario_id, acao, em) VALUES (?, ?, ?, ?)')->execute([$aid, $uid, 'enviou', agora()]);
            db()->prepare('UPDATE calc_indicacoes SET atualizado_em = ? WHERE id = ?')->execute([agora(), $id]);
            enviar(['id' => $aid]);

        case 'arquivosIndicacao':
            $id = (int)($req['id'] ?? 0);
            $s = db()->prepare('SELECT * FROM calc_indicacoes WHERE id = ?'); $s->execute([$id]); $x = $s->fetch();
            if (!$x || !ind_le($me, $x)) falha($x && $me['nivel'] === 'fera_consig' ? 'Pegue o cliente para abrir os documentos dele.' : 'Indicação não encontrada.', $x ? 403 : 404);
            $soLeitura = !ind_pode_ver($me, $x);   // supervisor/regional acompanhando: sabe que o documento existe, mas não abre
            $s = db()->prepare('SELECT id, nome, tipo_doc, mime, tamanho, enviado_por, criado_em, reaproveitado_de FROM calc_ind_arquivos WHERE indicacao_id = ? AND removido_em IS NULL ORDER BY id'); $s->execute([$id]);
            $atende = ind_atende($me); $resp = (int)($x['responsavel_id'] ?? 0);
            // quem enviou abre o que ele mesmo mandou e o que quem atende anexou no ticket (ex.: o print dos contratos disponíveis); reaproveitado: só sabe que está guardado
            $arqs = array_map(function ($a) use ($atende, $uid, $resp, $soLeitura) { $ok = !$soLeitura && $atende || !$soLeitura && (((int)$a['enviado_por'] === $uid || ($resp && (int)$a['enviado_por'] === $resp)) && $a['reaproveitado_de'] === null);
                $a['id'] = (int)$a['id']; $a['tamanho'] = (int)$a['tamanho']; $a['enviado_por_nome'] = nome_pessoa($a['enviado_por']); $a['enviado_por'] = (string)$a['enviado_por'];
                $a['reaproveitado'] = $a['reaproveitado_de'] !== null; $a['pode_abrir'] = $ok; unset($a['reaproveitado_de']);
                if (!$ok) $a['nome'] = ($a['tipo_doc'] ?: 'Documento') . ' (guardado)';   // quem indica não vê nem o nome do arquivo de outra indicação
                return $a; }, $s->fetchAll());
            enviar(['arquivos' => $arqs, 'tipos' => IND_TIPOS_DOC, 'pode_remover' => ind_chefe($me) || $me['nivel'] === 'master', 'max' => IND_ARQ_MAX, 'max_qtd' => IND_ARQ_POR_INDICACAO]);

        case 'abrirArquivoIndicacao':
            // devolve o próprio arquivo (só para quem pode ver); cada abertura fica registrada
            $aid = (int)($req['id'] ?? 0);
            $s = db()->prepare('SELECT a.*, i.de_id, i.responsavel_id FROM calc_ind_arquivos a JOIN calc_indicacoes i ON i.id = a.indicacao_id WHERE a.id = ?'); $s->execute([$aid]); $a = $s->fetch();
            if (!$a || (!ind_pode_ver($me, $a) && !ind_docs_pode($me)) || ($a['removido_em'] !== null && !ind_docs_pode($me))) falha('Documento não encontrado.', 404);   // tirado da indicação: só quem controla os documentos abre
            if (!ind_atende($me) && !ind_docs_pode($me) && (((int)$a['enviado_por'] !== $uid && (int)$a['enviado_por'] !== (int)$a['responsavel_id']) || $a['reaproveitado_de'] !== null)) falha('Este documento foi reaproveitado de outra indicação: só o time da Calculadora abre.', 403);   // quem indica só abre o que ele mesmo enviou
            $caminho = __DIR__ . '/documentos/' . $a['arquivo'];
            if (!preg_match('#^\d{4}/\d{2}/[a-f0-9]{40}\.bin$#', $a['arquivo']) || !is_file($caminho)) falha('O arquivo não está mais no servidor.', 404);
            db()->prepare('INSERT INTO calc_ind_acessos (arquivo_id, usuario_id, acao, em) VALUES (?, ?, ?, ?)')->execute([$aid, $uid, 'abriu', agora()]);
            session_write_close();
            header('Content-Type: ' . $a['mime']);
            header('Content-Length: ' . filesize($caminho));
            header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($a['nome']));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
            readfile($caminho);
            exit;

        case 'removerArquivoIndicacao':
            // o documento sai da indicação, mas o arquivo continua guardado no servidor (fica registrado quem tirou)
            if (!ind_chefe($me) && $me['nivel'] !== 'master') falha('Só o coordenador de consignado (ou superior) tira documentos.', 403);
            $aid = (int)($req['id'] ?? 0);
            db()->prepare('UPDATE calc_ind_arquivos SET removido_por = ?, removido_em = ? WHERE id = ? AND removido_em IS NULL')->execute([$uid, agora(), $aid]);
            db()->prepare('INSERT INTO calc_ind_acessos (arquivo_id, usuario_id, acao, em) VALUES (?, ?, ?, ?)')->execute([$aid, $uid, 'removeu', agora()]);
            enviar(['ok' => true]);

        case 'chaveSgAuto':
            // robô dos Seguros (Extrator Produção Seguros do BI → Painel FAM + MED): chave própria, separada da Reconquista
            if (!seguros_valida($me)) falha('Somente o superintendente e o Master configuram o envio automático.', 403);
            $chave = null;
            if (!empty($req['gerar'])) { $chave = bin2hex(random_bytes(32)); db()->prepare('UPDATE perfis SET token_sg_auto = ? WHERE id = ?')->execute([hash('sha256', $chave), $uid]); }
            elseif (!empty($req['apagar'])) db()->prepare('UPDATE perfis SET token_sg_auto = NULL WHERE id = ?')->execute([$uid]);
            $s = db()->prepare('SELECT token_sg_auto FROM perfis WHERE id = ?'); $s->execute([$uid]); $tem = (bool)$s->fetchColumn();
            $ult = db()->query("SELECT arquivo, criado_em FROM parcial_seguros ORDER BY id DESC LIMIT 1")->fetch();
            enviar(['tem' => $tem, 'chave' => $chave, 'ultimo' => $ult ?: null]);

        case 'chaveRqAuto':
            // envio automático da base da Reconquista: gera (ou só informa) a chave do robô
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master configuram o envio automático.', 403);
            $chave = null;
            if (!empty($req['gerar'])) { $chave = bin2hex(random_bytes(32)); db()->prepare('UPDATE perfis SET token_rq_auto = ? WHERE id = ?')->execute([hash('sha256', $chave), $uid]); }
            elseif (!empty($req['apagar'])) db()->prepare('UPDATE perfis SET token_rq_auto = NULL WHERE id = ?')->execute([$uid]);
            $s = db()->prepare('SELECT token_rq_auto FROM perfis WHERE id = ?'); $s->execute([$uid]); $tem = (bool)$s->fetchColumn();
            $ult = [];
            foreach (db()->query("SELECT arquivo, linhas, criado_em FROM reconquista_envios WHERE arquivo LIKE 'Automático%' ORDER BY id DESC LIMIT 10")->fetchAll() as $e) $ult[] = $e;
            enviar(['tem' => $tem, 'chave' => $chave, 'ultimos' => $ult]);

        case 'buscarDocumentos':
            // procura o cliente pelo CPF ou pelo nome e traz as indicações com os documentos (inclusive os tirados) e os alertas de arquivo repetido
            if (!ind_docs_pode($me)) falha('Só o coordenador de consignado, a coordenadora da qualidade (ou superior) pesquisam os documentos.', 403);
            $q = trim((string)($req['q'] ?? '')); $dg = preg_replace('/\D/', '', $q);
            $pdo = db();
            if (strlen($dg) >= 3 && strlen($dg) === strlen(preg_replace('/[\s.\-\/]/', '', $q))) { $s = $pdo->prepare('SELECT * FROM calc_indicacoes WHERE cpf LIKE ? ORDER BY id DESC LIMIT 100'); $s->execute(['%' . $dg . '%']); }
            elseif (mb_strlen($q) >= 3) { $s = $pdo->prepare('SELECT * FROM calc_indicacoes WHERE LOWER(nome) LIKE ? ORDER BY id DESC LIMIT 100'); $s->execute(['%' . mb_strtolower($q) . '%']); }
            else falha('Digite pelo menos 3 letras do nome ou 3 números do CPF.');
            $inds = array_map('ind_publica', $s->fetchAll());
            $ids = array_column($inds, 'id'); $docs = [];
            if ($ids) {
                $s = $pdo->prepare('SELECT * FROM calc_ind_arquivos WHERE indicacao_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id'); $s->execute($ids);
                // o "CPF diferente" é conferido aqui no PHP (30/10/2026: comparar no MySQL dava "Illegal mix of collations" em alguns servidores)
                $dup = $pdo->prepare('SELECT DISTINCT i.id, i.cpf, i.nome FROM calc_ind_arquivos a JOIN calc_indicacoes i ON i.id = a.indicacao_id WHERE a.sha256 = ? AND a.indicacao_id <> ? LIMIT 30');
                $cpfDe = array_column($inds, 'cpf', 'id');
                foreach ($s->fetchAll() as $a) {
                    $dup->execute([$a['sha256'], $a['indicacao_id']]); $cpfEste = (string)($cpfDe[(int)$a['indicacao_id']] ?? '');
                    $rep = array_slice(array_values(array_filter($dup->fetchAll(), function ($d) use ($cpfEste) { return (string)($d['cpf'] ?? '') !== $cpfEste; })), 0, 5);
                    $docs[(int)$a['indicacao_id']][] = ['id' => (int)$a['id'], 'nome' => $a['nome'], 'tipo_doc' => $a['tipo_doc'], 'mime' => $a['mime'], 'tamanho' => (int)$a['tamanho'],
                        'enviado_por_nome' => nome_pessoa($a['enviado_por']), 'criado_em' => $a['criado_em'], 'removido' => $a['removido_em'] !== null, 'removido_por_nome' => $a['removido_por'] ? nome_pessoa($a['removido_por']) : null,
                        'repetido_em' => array_map(function ($d) { return ['indicacao' => (int)$d['id'], 'cpf' => $d['cpf'], 'nome' => $d['nome']]; }, $rep)];
                }
            }
            // anti-fraude: o histórico do atendimento e os contratos de cada indicação, e todos os contratos da Calculadora com o mesmo CPF
            $brutas = []; if ($ids) { $s = $pdo->prepare('SELECT * FROM calc_indicacoes WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'); $s->execute($ids); foreach ($s->fetchAll() as $b) $brutas[(int)$b['id']] = $b; }
            foreach ($inds as &$i) { $i['documentos'] = $docs[$i['id']] ?? []; $i['eventos'] = isset($brutas[$i['id']]) ? ind_eventos_de($brutas[$i['id']]) : []; $i['contratos'] = ind_contratos_de($i['id']); }
            unset($i);
            // tudo o que está ligado ao cliente (29/10/2026): contratos da Calculadora, pagos no DNA (Contratos fechados) e fechados registrados pelas feras,
            // achados pelo CPF ou pelo nome, mesmo sem indicação; agrupados por CPF (ou pelo nome, quando não tem CPF)
            $sy = json_decode((string)$pdo->query("SELECT valor FROM sistema WHERE chave = 'fdna_sync'")->fetchColumn(), true);
            if (!$sy || strtotime($sy['em']) < time() - 600) { try { fdna_sincronizar(); } catch (Throwable $e) { } }
            $porCpfQ = strlen($dg) >= 3 && strlen($dg) === strlen(preg_replace('/[\s.\-\/]/', '', $q));
            $cpfs = array_values(array_unique(array_filter(array_column($inds, 'cpf'))));
            $busca = function ($tab, $colNome, $ordem) use ($pdo, $porCpfQ, $dg, $q, $cpfs) {
                $w = [$porCpfQ ? 'cpf LIKE ?' : "LOWER($colNome) LIKE ?"]; $par = [$porCpfQ ? '%' . $dg . '%' : '%' . mb_strtolower($q) . '%'];
                if ($cpfs) { $w[] = 'cpf IN (' . implode(',', array_fill(0, count($cpfs), '?')) . ')'; $par = array_merge($par, $cpfs); }
                $s = $pdo->prepare("SELECT * FROM $tab WHERE (" . implode(' OR ', $w) . ") ORDER BY $ordem LIMIT 300"); $s->execute($par); return $s->fetchAll();
            };
            $nomeLoja = []; foreach ($pdo->query('SELECT id, nome FROM lojas')->fetchAll() as $l) $nomeLoja[(int)$l['id']] = $l['nome'];
            $cli = [];
            $grupo = function ($cpf, $nome) use (&$cli) { $k = $cpf ? 'c' . $cpf : 'n' . mb_strtolower(trim((string)$nome));
                if (!isset($cli[$k])) $cli[$k] = ['cpf' => $cpf ?: null, 'nome' => $nome, 'tickets' => [], 'calc' => [], 'dna' => [], 'fechados' => []];
                elseif (!$cli[$k]['nome'] && $nome) $cli[$k]['nome'] = $nome; return $k; };
            foreach ($inds as $i) $cli[$grupo($i['cpf'], $i['nome'])]['tickets'][] = $i['id'];
            foreach ($busca('calc_contratos', 'nome', 'data_digitacao DESC, id DESC') as $c) $cli[$grupo($c['cpf'], $c['nome'])]['calc'][] = calc_resumo($c);
            foreach ($busca('fechados_dna', 'cliente', 'data DESC, proposta DESC') as $r) $cli[$grupo($r['cpf'], $r['cliente'])]['dna'][] = ['proposta' => $r['proposta'], 'produto' => $r['produto'], 'valor' => $r['valor'] === null ? null : (float)$r['valor'], 'data' => $r['data'],
                'loja' => $r['loja_id'] !== null ? ($nomeLoja[(int)$r['loja_id']] ?? null) : null, 'loja_dna' => $r['loja_dna'], 'usuario_dna' => $r['usuario_dna'], 'fera' => $r['consultor_id'] !== null ? nome_pessoa($r['consultor_id']) : null, 'registrado' => $r['acionamento_id'] !== null];
            $s = $pdo->prepare("SELECT * FROM acionamentos WHERE resultado = 'fechou' AND (" . ($porCpfQ ? 'cpf LIKE ?' : 'LOWER(nome_cliente) LIKE ?') . ($cpfs ? ' OR (resultado = \'fechou\' AND cpf IN (' . implode(',', array_fill(0, count($cpfs), '?')) . '))' : '') . ') ORDER BY data_contato DESC, id DESC LIMIT 300');
            $s->execute(array_merge([$porCpfQ ? '%' . $dg . '%' : '%' . mb_strtolower($q) . '%'], $cpfs));
            foreach ($s->fetchAll() as $a) $cli[$grupo($a['cpf'], $a['nome_cliente'])]['fechados'][] = ['data' => $a['data_contato'], 'ade' => $a['ade'], 'valor' => $a['valor'] === null ? null : (float)$a['valor'], 'fera' => nome_pessoa($a['consultor_id']), 'observacao' => $a['observacao']];
            $cli = array_values($cli);
            usort($cli, function ($a, $b) { return (count($b['tickets']) + count($b['calc']) + count($b['dna']) + count($b['fechados'])) <=> (count($a['tickets']) + count($a['calc']) + count($a['dna']) + count($a['fechados'])); });
            enviar(['q' => $q, 'indicacoes' => $inds, 'clientes' => array_slice($cli, 0, 100), 'mais' => count($cli) > 100]);

        case 'acessosDocumento':
            if (!ind_docs_pode($me)) falha('Sem acesso.', 403);
            $s = db()->prepare('SELECT usuario_id, acao, em FROM calc_ind_acessos WHERE arquivo_id = ? ORDER BY id DESC LIMIT 200'); $s->execute([(int)($req['id'] ?? 0)]);
            enviar(array_map(function ($a) { return ['usuario' => nome_pessoa($a['usuario_id']), 'acao' => $a['acao'], 'em' => $a['em']]; }, $s->fetchAll()));

        case 'docsAnteriores':
            // ao indicar de novo o mesmo cliente: quais documentos já estão guardados (só o tipo e a data; o arquivo não aparece)
            if (!ind_envia($me) && !ind_atende($me)) falha('Sem acesso à Indicação.', 403);
            $cpf = preg_replace('/\D/', '', (string)($req['cpf'] ?? ''));
            if (!cpf_valido($cpf)) enviar(['docs' => [], 'renova' => IND_TIPOS_RENOVA]);
            enviar(['docs' => array_map(function ($a) { return ['id' => (int)$a['id'], 'tipo_doc' => $a['tipo_doc'] ?: 'Outro', 'data' => substr((string)$a['criado_em'], 0, 10)]; }, ind_docs_reaproveitaveis($cpf)), 'renova' => IND_TIPOS_RENOVA]);

        case 'salvarIndicacao':
            if (!ind_envia($me)) falha('Seu cargo não envia indicações.', 403);
            $d = is_array($req['dados'] ?? null) ? $req['dados'] : [];
            $nome = texto($d['nome'] ?? null, 150);
            $cpf = preg_replace('/\D/', '', (string)($d['cpf'] ?? ''));
            $tel = texto($d['telefone'] ?? null, 30);
            $produto = (string)($d['produto'] ?? '');
            // obrigatórios (29/10/2026): nome, CPF, telefone e o tipo (Consignado ou CLT/FGTS/Pessoal)
            if (!$nome) falha('Informe o nome do cliente.');
            if ($cpf === '') falha('Informe o CPF do cliente.');
            if (!cpf_valido($cpf)) falha('CPF inválido. Confira os dígitos.');
            if ($tel === null) falha('Informe o telefone do cliente (com DDD).');
            $dg = preg_replace('/\D/', '', $tel); if (strlen($dg) < 10 || strlen($dg) > 11) falha('Telefone com DDD, por favor.');
            if (!isset(IND_PRODUTOS[$produto])) falha('Escolha o tipo: Consignado ou CLT/FGTS/Pessoal.');
            $obs = texto($d['observacao'] ?? null, 2000);
            if ($obs && preg_match('/\bsenha\b/iu', $obs)) falha('Não envie senhas de clientes.');
            if ($cpf !== '') { $s = db()->prepare("SELECT id FROM calc_indicacoes WHERE cpf = ? AND status IN ('nova', 'atendimento')"); $s->execute([$cpf]); if ($s->fetchColumn()) falha('Este cliente já foi indicado e está na fila.'); }
            $extra = is_array($d['extra'] ?? null) ? array_slice($d['extra'], 0, 40) : null;   // campos que ainda vão ser definidos
            db()->prepare('INSERT INTO calc_indicacoes (de_id, loja_id, nome, cpf, telefone, observacao, dados, status, criado_em, atualizado_em, produto) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$uid, loja_de($uid, $perfis), $nome, $cpf ?: null, $tel, $obs, $extra ? json_encode($extra, JSON_UNESCAPED_UNICODE) : null, 'nova', agora(), agora(), $produto]);
            $novoId = (int)db()->lastInsertId(); $reap = 0;
            ind_evento($novoId, $uid, 'enviou', $obs);
            // documentos reaproveitados de indicações anteriores do mesmo CPF: a nova indicação aponta para o mesmo arquivo guardado
            $quer = array_map('intval', is_array($req['reaproveitar'] ?? null) ? $req['reaproveitar'] : []);
            if ($quer && $cpf !== '') {
                $pode = []; foreach (ind_docs_reaproveitaveis($cpf) as $a) $pode[(int)$a['id']] = $a;
                $ins = db()->prepare('INSERT INTO calc_ind_arquivos (indicacao_id, nome, tipo_doc, mime, tamanho, arquivo, sha256, enviado_por, criado_em, reaproveitado_de) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                foreach (array_slice(array_unique($quer), 0, IND_ARQ_POR_INDICACAO) as $q) { if (!isset($pode[$q])) continue; $a = $pode[$q];
                    $ins->execute([$novoId, $a['nome'], $a['tipo_doc'], $a['mime'], $a['tamanho'], $a['arquivo'], $a['sha256'], $a['enviado_por'], agora(), $q]);
                    db()->prepare('INSERT INTO calc_ind_acessos (arquivo_id, usuario_id, acao, em) VALUES (?, ?, ?, ?)')->execute([(int)db()->lastInsertId(), $uid, 'reaproveitou', agora()]); $reap++; }
            }
            enviar(['id' => $novoId, 'reaproveitados' => $reap]);

        case 'pegarIndicacao':
            // pega da fila: só uma pessoa consegue (quem chegar primeiro)
            if (!ind_atende($me)) falha('Seu cargo não atende indicações.', 403);
            $id = (int)($req['id'] ?? 0);
            $s = db()->prepare("UPDATE calc_indicacoes SET status = 'atendimento', etapa = 'digitacao', responsavel_id = ?, pego_em = ?, atualizado_em = ? WHERE id = ? AND status = 'nova' AND responsavel_id IS NULL");
            $s->execute([$uid, agora(), agora(), $id]);
            if (!$s->rowCount()) falha('Outra pessoa já pegou esta indicação.', 409);
            ind_evento($id, $uid, 'pegou', null, 'nova', 'atendimento');
            enviar(['ok' => true]);

        case 'statusIndicacao':
            $id = (int)($req['id'] ?? 0); $st = (string)($req['status'] ?? '');
            if (!in_array($st, IND_STATUS, true)) falha('Status inválido.');
            $s = db()->prepare('SELECT * FROM calc_indicacoes WHERE id = ?'); $s->execute([$id]); $x = $s->fetch();
            if (!$x) falha('Indicação não encontrada.', 404);
            $chefe = $me['nivel'] === 'coordenador' || nivel_n($me['nivel']) >= nivel_n('superintendente');
            if ($st === 'cancelada' && (int)$x['de_id'] === $uid && $x['status'] === 'nova') { /* quem enviou pode cancelar enquanto ninguém pegou */ }
            elseif (!ind_atende($me) || (!$chefe && (int)$x['responsavel_id'] !== $uid)) falha('Só quem pegou a indicação (ou o coordenador) muda o status.', 403);
            // devolutiva: obrigatória para quem atende ao finalizar ou devolver para a fila (fica no histórico e quem enviou vê)
            $txt = ind_texto_devolutiva($req['texto'] ?? null);
            $doRemetente = (int)$x['de_id'] === $uid && $st === 'cancelada' && $x['status'] === 'nova';
            if (!$doRemetente && in_array($st, ['concluida', 'sem_sucesso', 'nova', 'cancelada'], true) && mb_strlen((string)$txt) < 5) falha('Escreva a devolutiva: o que aconteceu com o cliente (quem enviou vai ler).');
            if ($st === $x['status']) falha('A indicação já está com esse status.');
            $motivo = null;
            if ($st === 'sem_sucesso') { $motivo = (string)($req['motivo'] ?? ''); if (!in_array($motivo, IND_MOTIVOS, true)) falha('Escolha a justificativa do cancelamento.'); $txt = 'Justificativa: ' . $motivo . "\n" . $txt; }
            $resp = $st === 'nova' ? null : ($x['responsavel_id'] ?? $uid);
            $fim = in_array($st, ['concluida', 'sem_sucesso', 'cancelada'], true) ? agora() : null;
            if ($st === 'nova') db()->prepare('UPDATE calc_indicacoes SET etapa = NULL WHERE id = ?')->execute([$id]);
            db()->prepare('UPDATE calc_indicacoes SET status = ?, responsavel_id = ?, pego_em = CASE WHEN ? IS NULL THEN NULL ELSE pego_em END, aguardando = 0, atualizado_em = ?, motivo = ?, finalizado_em = ? WHERE id = ?')->execute([$st, $resp, $resp, agora(), $motivo, $fim, $id]);
            ind_evento($id, $uid, 'status', $txt, $x['status'], $st);
            enviar(['ok' => true]);

        case 'etapaIndicacao':
            // esteira do ticket (04/11/2026): em atendimento, quem atende move entre "Pendente de digitação" e "Aguardando banco"
            $id = (int)($req['id'] ?? 0); $et = (string)($req['etapa'] ?? '');
            if (!isset(IND_ETAPAS[$et])) falha('Etapa inválida.');
            $s = db()->prepare('SELECT * FROM calc_indicacoes WHERE id = ?'); $s->execute([$id]); $x = $s->fetch();
            if (!$x) falha('Indicação não encontrada.', 404);
            $chefe = $me['nivel'] === 'coordenador' || nivel_n($me['nivel']) >= nivel_n('superintendente');
            if (!ind_atende($me) || (!$chefe && (int)$x['responsavel_id'] !== $uid)) falha('Só quem pegou a indicação (ou o coordenador) muda a etapa.', 403);
            if ($x['status'] !== 'atendimento') falha('O ticket não está em atendimento.');
            $ant = $x['etapa'] ?: 'digitacao'; if ($ant === $et) falha('O ticket já está nessa etapa.');
            $txt = ind_texto_devolutiva($req['texto'] ?? null);
            db()->prepare('UPDATE calc_indicacoes SET etapa = ?, atualizado_em = ? WHERE id = ?')->execute([$et, agora(), $id]);
            ind_evento($id, $uid, 'etapa', $txt, $ant, $et);
            enviar(['ok' => true]);

        case 'mensagemIndicacao':
            // devolutiva / resposta no ticket: quem enviou, quem atende e o coordenador (para cima)
            $id = (int)($req['id'] ?? 0);
            $s = db()->prepare('SELECT * FROM calc_indicacoes WHERE id = ?'); $s->execute([$id]); $x = $s->fetch();
            if (!$x || !ind_pode_ver($me, $x)) falha('Indicação não encontrada.', 404);
            $txt = ind_texto_devolutiva($req['texto'] ?? null);
            // documentos anexados junto (já enviados um a um pelo site): ficam citados na mensagem do histórico
            $anexos = array_values(array_filter(array_map(function ($n) { return texto($n, 200); }, array_slice(is_array($req['anexos'] ?? null) ? $req['anexos'] : [], 0, IND_ARQ_POR_INDICACAO))));
            if (mb_strlen((string)$txt) < 2 && !$anexos) falha('Escreva a mensagem ou anexe um documento.');
            if ($anexos) $txt = trim(($txt ?? '') . "\n\n📎 Documento" . (count($anexos) === 1 ? '' : 's') . ' anexado' . (count($anexos) === 1 ? '' : 's') . ': ' . implode(', ', $anexos));
            // pergunta para quem enviou: o ticket fica "aguardando a sua resposta" para ele; a resposta de quem enviou tira o aguardando
            $pergunta = !empty($req['pergunta']) && (int)$x['de_id'] !== $uid && ind_atende($me);
            $resposta = (int)$x['de_id'] === $uid && (int)($x['aguardando'] ?? 0) === 1;
            ind_evento($id, $uid, $pergunta ? 'pergunta' : ($resposta ? 'resposta' : 'mensagem'), $txt);
            if ($pergunta) db()->prepare('UPDATE calc_indicacoes SET aguardando = 1 WHERE id = ?')->execute([$id]);
            if ($resposta) db()->prepare('UPDATE calc_indicacoes SET aguardando = 0 WHERE id = ?')->execute([$id]);
            enviar(['ok' => true]);

        case 'indicacaoHistorico':
            // o histórico do ticket (do envio até a finalização); abrir marca como lido
            $id = (int)($req['id'] ?? 0);
            $s = db()->prepare('SELECT * FROM calc_indicacoes WHERE id = ?'); $s->execute([$id]); $x = $s->fetch();
            if (!$x || !ind_le($me, $x)) falha('Indicação não encontrada.', 404);
            $ev = ind_eventos_de($x);
            ind_marcar_lida($id, $uid);
            // coordenação: para quem dá para transferir o ticket (Fera Consignado e coordenador de consignado ativos)
            $para = [];
            if (ind_chefe($me) && in_array($x['status'], ['nova', 'atendimento'], true)) foreach ($perfis as $p) if ((int)$p['ativo'] && in_array($p['nivel'], ['fera_consig', 'coordenador'], true) && (int)$p['id'] !== (int)$x['responsavel_id']) $para[] = ['id' => (string)$p['id'], 'nome' => $p['nome'], 'nivel' => $p['nivel']];
            usort($para, function ($a, $b) { return strcmp($a['nivel'], $b['nivel']) ?: strcmp($a['nome'], $b['nome']); });
            enviar(['indicacao' => ind_publica($x), 'eventos' => $ev, 'contratos' => ind_contratos_de($id), 'transferir_para' => $para]);

        case 'editarIndicacao':
            // o coordenador de consignado (ou acima) corrige nome, CPF, telefone e tipo digitados errado por quem indicou; o "antes → depois" fica no histórico do ticket
            if (!ind_chefe($me)) falha('Só o coordenador de consignado (ou acima) corrige os dados da indicação.', 403);
            $id = (int)($req['id'] ?? 0);
            $s = db()->prepare('SELECT * FROM calc_indicacoes WHERE id = ?'); $s->execute([$id]); $x = $s->fetch();
            if (!$x) falha('Indicação não encontrada.', 404);
            $nome = texto($req['nome'] ?? null, 150); $cpf = preg_replace('/\D/', '', (string)($req['cpf'] ?? '')); $tel = texto($req['telefone'] ?? null, 30); $prod = (string)($req['produto'] ?? '');
            if (!$nome) falha('Informe o nome do cliente.');
            if ($cpf === '' || !cpf_valido($cpf)) falha('CPF inválido. Confira os dígitos.');
            $dg = preg_replace('/\D/', '', (string)$tel); if (strlen($dg) < 10 || strlen($dg) > 11) falha('Telefone com DDD, por favor.');
            if (!isset(IND_PRODUTOS[$prod])) falha('Escolha o tipo: Consignado ou CLT/FGTS/Pessoal.');
            $fmtCpf = function ($c) { return $c && strlen($c) === 11 ? substr($c, 0, 3) . '.' . substr($c, 3, 3) . '.' . substr($c, 6, 3) . '-' . substr($c, 9) : ($c ?: '—'); };
            $mud = [];
            if ((string)$x['nome'] !== $nome) $mud[] = 'Nome: ' . ($x['nome'] ?: '—') . ' → ' . $nome;
            if ((string)$x['cpf'] !== $cpf) $mud[] = 'CPF: ' . $fmtCpf($x['cpf']) . ' → ' . $fmtCpf($cpf);
            if ((string)$x['telefone'] !== (string)$tel) $mud[] = 'Telefone: ' . ($x['telefone'] ?: '—') . ' → ' . $tel;
            if ((string)$x['produto'] !== $prod) $mud[] = 'Tipo: ' . (IND_PRODUTOS[$x['produto']] ?? '—') . ' → ' . IND_PRODUTOS[$prod];
            if (!$mud) falha('Nada mudou.');
            if ($cpf !== (string)$x['cpf'] && in_array($x['status'], ['nova', 'atendimento'], true)) { $q = db()->prepare("SELECT id FROM calc_indicacoes WHERE cpf = ? AND id <> ? AND status IN ('nova', 'atendimento')"); $q->execute([$cpf, $id]); if ($q->fetchColumn()) falha('Já existe outra indicação aberta com este CPF.'); }
            $obs = ind_texto_devolutiva($req['motivo'] ?? null);
            db()->prepare('UPDATE calc_indicacoes SET nome = ?, cpf = ?, telefone = ?, produto = ?, atualizado_em = ? WHERE id = ?')->execute([$nome, $cpf, $tel, $prod, agora(), $id]);
            ind_evento($id, $uid, 'editou', 'Dados corrigidos — ' . implode('; ', $mud) . ($obs ? "\nObservação: " . $obs : ''));
            enviar(['ok' => true, 'mudancas' => $mud]);

        case 'transferirIndicacao':
            // a coordenação passa o ticket (na fila ou em atendimento) para um Fera Consignado ou outro coordenador; fica no histórico com o motivo
            if (!ind_chefe($me)) falha('Só o coordenador de consignado (ou acima) transfere tickets.', 403);
            $id = (int)($req['id'] ?? 0); $para = (int)($req['para_id'] ?? 0);
            $s = db()->prepare('SELECT * FROM calc_indicacoes WHERE id = ?'); $s->execute([$id]); $x = $s->fetch();
            if (!$x) falha('Indicação não encontrada.', 404);
            if (!in_array($x['status'], ['nova', 'atendimento'], true)) falha('Ticket finalizado não é transferido. Reabra ou crie outra indicação.');
            $dest = null; foreach ($perfis as $p) if ((int)$p['id'] === $para) $dest = $p;
            if (!$dest || !(int)$dest['ativo'] || !in_array($dest['nivel'], ['fera_consig', 'coordenador'], true)) falha('Escolha um Fera Consignado ou coordenador de consignado ativo.');
            if ((int)$x['responsavel_id'] === $para) falha('O ticket já está com essa pessoa.');
            $motivo = ind_texto_devolutiva($req['motivo'] ?? null);
            if (mb_strlen((string)$motivo) < 3) falha('Escreva o motivo da transferência (fica no histórico do ticket).');
            $antes = $x['responsavel_id'] ? nome_pessoa($x['responsavel_id']) : 'fila';
            db()->prepare("UPDATE calc_indicacoes SET responsavel_id = ?, status = 'atendimento', pego_em = COALESCE(pego_em, ?), atualizado_em = ? WHERE id = ?")->execute([$para, agora(), agora(), $id]);
            ind_evento($id, $uid, 'transferiu', 'Transferido de ' . $antes . ' para ' . $dest['nome'] . '. Motivo: ' . $motivo, $x['status'], 'atendimento');
            enviar(['ok' => true, 'para' => $dest['nome']]);

        case 'calcContratos':
            if (!calc_ve($me)) falha('Sem acesso à Calculadora.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');
            $ini = $mes . '-01'; $fim = date('Y-m-t', strtotime($ini));
            $pdo = db();
            $s = $pdo->prepare("SELECT * FROM calc_contratos WHERE ((status IN " . CALC_PAGOS_SQL . " AND data_pagamento BETWEEN ? AND ?) OR (status NOT IN " . CALC_PAGOS_SQL . " AND data_digitacao BETWEEN ? AND ?)) ORDER BY data_digitacao DESC, id DESC");
            $s->execute([$ini, $fim, $ini, $fim]);
            $meses = [];
            foreach ($pdo->query("SELECT DISTINCT substr(CASE WHEN status IN " . CALC_PAGOS_SQL . " THEN data_pagamento ELSE data_digitacao END, 1, 7) m FROM calc_contratos")->fetchAll(PDO::FETCH_COLUMN) as $m) if ($m) $meses[] = $m;
            // meses passados importados das abas mensais da planilha (só o resumo: não há contrato por contrato)
            $hist = null; $mesesHist = [];
            try {
                $mesesHist = $pdo->query('SELECT mes FROM calc_meses')->fetchAll(PDO::FETCH_COLUMN);
                $sh = $pdo->prepare('SELECT aba, dados, criado_em FROM calc_meses WHERE mes = ?'); $sh->execute([$mes]); $h = $sh->fetch();
                if ($h) $hist = ['aba' => $h['aba'], 'importado_em' => str_replace(' ', 'T', (string)$h['criado_em'])] + (json_decode($h['dados'], true) ?: []);
            } catch (Throwable $e) { /* tabela ainda não criada */ }
            $per = calc_periodos();
            $meses = array_values(array_unique(array_merge($meses, $mesesHist, array_keys($per))));
            if (!in_array(date('Y-m'), $meses, true)) $meses[] = date('Y-m');
            rsort($meses);
            $p = $per[$mes] ?? null;
            $periodo = ['mes' => $mes, 'status' => $p['status'] ?? 'aberto', 'iniciado' => (bool)$p, 'fechado_em' => $p && $p['fechado_em'] ? str_replace(' ', 'T', (string)$p['fechado_em']) : null,
                'fechado_por' => $p && $p['fechado_por'] ? nome_pessoa($p['fechado_por']) : null, 'config' => calc_cfg_de($mes, $per)];
            $sp = $pdo->prepare('SELECT * FROM parcial_calc WHERE mes = ? ORDER BY id DESC LIMIT 1'); $sp->execute([$mes]); $pub = calc_pub_info($sp->fetch());
            if ($pub) { $pub['mudou'] = calc_foto($mes)[1] !== $pub['hash']; unset($pub['hash']); }   // contratos alterados depois do último envio
            $lista = $s->fetchAll(); $tudo = calc_pode($me);
            if (!$tudo) $lista = array_values(array_filter($lista, function ($c) use ($me) { return calc_meu($me, $c); }));   // Fera Consignado: só os dele
            // fila de aprovação (todos os meses): os Pagos esperando o coordenador
            $aprovar = $tudo ? array_map('calc_publico', $pdo->query("SELECT * FROM calc_contratos WHERE status = 'pago_aprovar' ORDER BY data_pagamento, id")->fetchAll()) : [];
            enviar(['mes' => $mes, 'meses' => $meses, 'contratos' => array_map('calc_publico', $lista), 'hist' => $tudo ? $hist : null, 'liberado' => CALC_LIBERADO, 'periodo' => $periodo, 'publicada' => $tudo ? $pub : null,
                'tudo' => $tudo, 'aprova' => calc_aprova($me), 'aprovar' => $aprovar]);

        case 'calcPublicar':
            // envia os contratos do mês para a Parcial › Calculadora (uma foto: o que mudar depois só aparece no próximo envio)
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês inválido.');
            [$rows, $hash] = calc_foto($mes);
            if (!$rows) falha('Não há contratos em ' . calc_mes_nome($mes) . ' para enviar.');
            $pdo = db(); $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO parcial_calc (mes, dados, hash, n, criado_em, criado_por) VALUES (?, ?, ?, ?, ?, ?)')->execute([$mes, json_encode($rows, JSON_UNESCAPED_UNICODE), $hash, count($rows), agora(), $uid]);
            // guarda os 30 últimos envios de cada mês
            $ids = $pdo->prepare('SELECT id FROM parcial_calc WHERE mes = ? ORDER BY id DESC'); $ids->execute([$mes]); $velhos = array_slice($ids->fetchAll(PDO::FETCH_COLUMN), 30);
            if ($velhos) $pdo->exec('DELETE FROM parcial_calc WHERE id IN (' . implode(',', array_map('intval', $velhos)) . ')');
            $pdo->commit();
            $pagos = array_filter($rows, function ($c) { return $c['status'] === 'pago'; });
            enviar(['mes' => $mes, 'n' => count($rows), 'pagos' => count($pagos), 'conta' => round(array_sum(array_map(function ($c) { return (float)$c['valor_calc']; }, $pagos)), 2)]);

        case 'calcDespublicar':
            // remove o último envio (do mês escolhido): a Parcial volta para o envio anterior, se houver
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês inválido.');
            $pdo = db();
            $s = $pdo->prepare('SELECT * FROM parcial_calc WHERE mes = ? ORDER BY id DESC LIMIT 1'); $s->execute([$mes]); $ult = $s->fetch();
            if (!$ult) falha('Não há parcial de ' . calc_mes_nome($mes) . ' para remover.');
            $pdo->prepare('DELETE FROM parcial_calc WHERE id = ?')->execute([(int)$ult['id']]);
            $s->execute([$mes]); $ant = calc_pub_info($s->fetch()); if ($ant) unset($ant['hash']);
            enviar(['removida' => calc_pub_info($ult) ? array_diff_key(calc_pub_info($ult), ['hash' => 1]) : null, 'agora' => $ant]);

        case 'parcialCalc':
            // Parcial › Calculadora (28/10/2026): a última parcial enviada pelo coordenador, para todos (sem documento, telefone nem observação).
            // Quem vê tudo (superintendente, Master, coordenador de consignado, coordenadora da qualidade e o Fera Consignado): a empresa inteira;
            // o regional: a regional dele; as lojas: o ranking das lojas da regional e o detalhe da própria loja
            // mostra a última parcial ENVIADA pelo coordenador (Contratos › Enviar para a Parcial), não os contratos ao vivo
            $pdo = db();
            $meses = $pdo->query('SELECT DISTINCT mes FROM parcial_calc ORDER BY mes DESC')->fetchAll(PDO::FETCH_COLUMN);
            $mes = (string)($req['mes'] ?? ''); if (!in_array($mes, $meses, true)) $mes = $meses[0] ?? null;
            if (!$mes) enviar(['vazio' => true]);
            $sp = $pdo->prepare('SELECT * FROM parcial_calc WHERE mes = ? ORDER BY id DESC LIMIT 1'); $sp->execute([$mes]); $foto = $sp->fetch();
            $codDe = []; foreach ($perfis as $p) if ($p['nivel'] === 'regional' && $p['codigo']) $codDe[(int)$p['id']] = strtoupper(trim($p['codigo']));
            $lojaInfo = []; foreach ($pdo->query('SELECT id, nome, regional_id FROM lojas')->fetchAll() as $l) $lojaInfo[(int)$l['id']] = ['nome' => $l['nome'], 'reg' => $codDe[(int)$l['regional_id']] ?? ''];
            $todas = ve_todas_regionais($me) || $me['nivel'] === 'fera_consig';
            $minhaReg = $todas ? null : minha_regional_codigo($me, $perfis);
            $minhaLoja = $todas || $me['nivel'] === 'regional' ? null : loja_de($uid, $perfis);
            if (!$todas && !$minhaReg && !$minhaLoja) enviar(['mes' => $mes, 'sem_escopo' => true]);
            $z = function ($nome, $extra = []) { return $extra + ['nome' => $nome, 'conta' => 0.0, 'total' => 0.0, 'qtd' => 0, 'port' => 0.0, 'dig' => 0]; };
            $soma = function (&$x, $c) { if ($c['status'] === 'pago') { $x['conta'] += (float)$c['valor_calc']; $x['total'] += (float)$c['valor_contrato']; $x['qtd']++; if (in_array(mb_strtoupper((string)$c['produto']), ['PORT', 'REFIN PORT'], true)) $x['port'] += (float)$c['valor_calc']; } else $x['dig']++; };
            $lojasAll = []; $regs = []; $vend = []; $prod = []; $tot = $z('Total'); $lista = []; $nCanc = 0;
            foreach ((json_decode($foto['dados'], true) ?: []) as $c) {
                $lid = $c['loja_id'] !== null ? (int)$c['loja_id'] : null;
                $canc = $c['status'] === 'cancelado';
                $nomeL = $lid !== null && isset($lojaInfo[$lid]) ? $lojaInfo[$lid]['nome'] : (trim((string)$c['loja_nome']) ?: 'Sem loja');
                $reg = $lid !== null && isset($lojaInfo[$lid]) && $lojaInfo[$lid]['reg'] ? $lojaInfo[$lid]['reg'] : (strtoupper(trim((string)$c['regional'])) ?: 'Sem regional');
                $kL = $lid !== null ? 'l' . $lid : 'n' . mb_strtoupper($nomeL);
                if (!isset($lojasAll[$kL])) $lojasAll[$kL] = $z($nomeL, ['reg' => $reg, 'minha' => $lid !== null && $lid === $minhaLoja]);
                if (!$canc) $soma($lojasAll[$kL], $c);
                // o que entra no detalhe: tudo (quem vê tudo), a regional (regional) ou a loja (lojas)
                $noEscopo = $todas || ($minhaLoja !== null ? $lid === $minhaLoja : $reg === $minhaReg);
                if (!$noEscopo) continue;
                // lista dos contratos (sem documento, telefone nem observação)
                $cpf = (string)$c['cpf'];
                $lista[] = ['id' => (int)$c['id'], 'loja' => $nomeL, 'reg' => $reg, 'vendedor' => $c['vendedor'], 'cliente' => $c['nome'], 'cpf' => strlen($cpf) === 11 ? substr($cpf, 0, 3) . '.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-' . substr($cpf, 9, 2) : '',
                    'ade' => $c['ade'], 'produto' => $c['produto'], 'banco' => $c['banco'], 'convenio' => $c['convenio'], 'prazo' => $c['prazo'] === null ? null : (int)$c['prazo'], 'origem' => $c['origem'], 'status' => $c['status'],
                    'valor_contrato' => $c['valor_contrato'] === null ? null : (float)$c['valor_contrato'], 'valor_calc' => $c['valor_calc'] === null ? null : (float)$c['valor_calc'], 'digitado_em' => $c['data_digitacao'], 'pago_em' => $c['data_pagamento']];
                if ($canc) { $nCanc++; continue; }
                $soma($tot, $c);
                if (!isset($regs[$reg])) $regs[$reg] = $z($reg); $soma($regs[$reg], $c);
                $kv = mb_strtoupper(trim((string)$c['vendedor'])) . '|' . $kL;
                if (trim((string)$c['vendedor']) !== '') { if (!isset($vend[$kv])) $vend[$kv] = $z(trim((string)$c['vendedor']), ['loja' => $nomeL]); $soma($vend[$kv], $c); }
                $pr = mb_strtoupper(trim((string)$c['produto'])) ?: 'Sem produto'; if (!isset($prod[$pr])) $prod[$pr] = $z($pr); $soma($prod[$pr], $c);
            }
            $ord = function ($a) { $a = array_values($a); usort($a, function ($x, $y) { return $y['conta'] <=> $x['conta'] ?: $y['qtd'] <=> $x['qtd'] ?: strcmp($x['nome'], $y['nome']); }); return $a; };
            $rank = null; $todasL = $ord($lojasAll);
            if ($minhaLoja !== null) foreach ($todasL as $i => $l) if ($l['minha']) { $rank = ['pos' => $i + 1, 'de' => count(array_filter($todasL, function ($x) { return $x['qtd'] > 0; }))]; break; }
            // lojas mostradas: todas (quem vê tudo) ou as da regional (regional e lojas); se a loja não tem regional, só ela
            $lojasV = array_values(array_filter($todasL, function ($l) use ($todas, $minhaReg, $minhaLoja) { return $todas || ($minhaReg ? $l['reg'] === $minhaReg : $l['minha']); }));
            $per = calc_periodos(); $cfg = calc_cfg_de($mes, $per);
            $nomeMinha = $minhaLoja !== null ? ($lojaInfo[$minhaLoja]['nome'] ?? '') : null;
            $atu = $foto['criado_em'];
            enviar(['mes' => $mes, 'meses' => $meses, 'escopo' => $todas ? 'todas' : ($minhaLoja !== null ? 'loja' : 'regional'), 'regional' => $minhaReg, 'loja' => $nomeMinha,
                'fechado' => ($per[$mes]['status'] ?? '') === 'fechado', 'meta' => $todas ? ($cfg['meta'] ?? null) : null, 'atualizado_em' => $atu ? str_replace(' ', 'T', (string)$atu) : null,
                'tot' => $tot, 'regionais' => $todas ? $ord($regs) : [], 'lojas' => $lojasV, 'vendedores' => $ord($vend), 'produtos' => $ord($prod), 'rank' => $rank, 'contratos' => array_slice($lista, 0, 5000), 'cancelados' => $nCanc]);

        case 'calcMeses':
            // a tela de meses: situação, números e o registro de cada mês
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $pdo = db(); $per = calc_periodos(); $lin = [];
            foreach ($pdo->query("SELECT substr(CASE WHEN status IN " . CALC_PAGOS_SQL . " THEN data_pagamento ELSE data_digitacao END, 1, 7) m, status, COUNT(*) n, SUM(COALESCE(valor_calc, 0)) conta, SUM(COALESCE(valor_contrato, 0)) total FROM calc_contratos GROUP BY m, status")->fetchAll() as $x) {
                if (!$x['m']) continue; $l = &$lin[$x['m']]; $l = $l ?? ['pagos' => 0, 'conta' => 0.0, 'total' => 0.0, 'digitados' => 0, 'cancelados' => 0];
                if ($x['status'] === 'pago') { $l['pagos'] += (int)$x['n']; $l['conta'] += (float)$x['conta']; $l['total'] += (float)$x['total']; }
                elseif (in_array($x['status'], ['cancelado', 'reprovado'], true)) $l['cancelados'] += (int)$x['n']; else $l['digitados'] += (int)$x['n'];   // em andamento: digitado, análise, pendente, saldo retornado, pago esperando aprovação
                unset($l);
            }
            $hist = []; foreach ($pdo->query('SELECT mes, dados FROM calc_meses')->fetchAll() as $h) { $d = json_decode($h['dados'], true) ?: []; $hist[$h['mes']] = ['conta' => (float)($d['totais']['conta'] ?? 0), 'pagos' => (int)($d['qtd'] ?? 0)]; }
            $todos = array_unique(array_merge(array_keys($per), array_keys($lin), array_keys($hist), [date('Y-m')])); rsort($todos);
            $lista = [];
            foreach ($todos as $m) {
                $p = $per[$m] ?? null; $l = $lin[$m] ?? null; $cfg = calc_cfg_de($m, $per);
                $lista[] = ['mes' => $m, 'status' => $p['status'] ?? 'aberto', 'iniciado' => (bool)$p, 'iniciado_em' => $p ? str_replace(' ', 'T', (string)$p['iniciado_em']) : null, 'iniciado_por' => $p && $p['iniciado_por'] ? nome_pessoa($p['iniciado_por']) : null,
                    'fechado_em' => $p && $p['fechado_em'] ? str_replace(' ', 'T', (string)$p['fechado_em']) : null, 'fechado_por' => $p && $p['fechado_por'] ? nome_pessoa($p['fechado_por']) : null,
                    'pagos' => $l ? $l['pagos'] : ($hist[$m]['pagos'] ?? 0), 'conta' => round($l ? $l['conta'] : ($hist[$m]['conta'] ?? 0), 2), 'digitados' => $l['digitados'] ?? 0, 'so_resumo' => !$l && isset($hist[$m]), 'meta' => $cfg['meta'] ?? null];
            }
            $ultimo = max(array_merge(array_keys($per), [date('Y-m')]));
            $prox = calc_mes_seguinte($ultimo);   // o mês atual já vale (aberto) mesmo sem registro
            $log = array_map(function ($x) { return ['mes' => $x['mes'], 'acao' => $x['acao'], 'motivo' => $x['motivo'], 'usuario' => nome_pessoa($x['usuario_id']), 'em' => str_replace(' ', 'T', (string)$x['em'])]; },
                $pdo->query('SELECT * FROM calc_periodos_log ORDER BY id DESC LIMIT 100')->fetchAll());
            enviar(['meses' => $lista, 'proximo' => $prox, 'pode_iniciar' => $prox <= calc_mes_seguinte(date('Y-m')), 'log' => $log, 'padrao' => CALC_CFG_PADRAO]);

        case 'calcMesIniciar':
            // começa um mês com a configuração do anterior (pode já fechar o anterior)
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $mes = (string)($req['mes'] ?? '');
            if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês inválido.');
            if ($mes > calc_mes_seguinte(date('Y-m'))) falha('Só dá para iniciar até o mês que vem.');
            $per = calc_periodos();
            if (isset($per[$mes])) falha('O mês de ' . calc_mes_nome($mes) . ' já foi iniciado.');
            $cfg = calc_cfg_limpar(isset($req['config']) && is_array($req['config']) ? $req['config'] : calc_cfg_de($mes, $per));
            $pdo = db(); $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO calc_periodos (mes, status, config, iniciado_em, iniciado_por) VALUES (?, ?, ?, ?, ?)')->execute([$mes, 'aberto', json_encode($cfg, JSON_UNESCAPED_UNICODE), agora(), $uid]);
            calc_log_mes($mes, 'iniciou', null, $uid);
            $ant = date('Y-m', strtotime($mes . '-01 -1 month')); $fechouAnt = false;
            if (!empty($req['fechar_anterior']) && ($per[$ant]['status'] ?? 'aberto') !== 'fechado') {
                if (isset($per[$ant])) $pdo->prepare("UPDATE calc_periodos SET status = 'fechado', fechado_em = ?, fechado_por = ? WHERE mes = ?")->execute([agora(), $uid, $ant]);
                else $pdo->prepare('INSERT INTO calc_periodos (mes, status, config, iniciado_em, iniciado_por, fechado_em, fechado_por) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$ant, 'fechado', json_encode(calc_cfg_de($ant, $per), JSON_UNESCAPED_UNICODE), agora(), $uid, agora(), $uid]);
                calc_log_mes($ant, 'fechou', null, $uid); $fechouAnt = true;
            }
            $pdo->commit();
            enviar(['mes' => $mes, 'fechou_anterior' => $fechouAnt ? $ant : null]);

        case 'calcMesConfig':
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês inválido.');
            $per = calc_periodos(); calc_trava($mes, calc_fechados(), 'mudar a configuração');
            $cfg = calc_cfg_limpar($req['config'] ?? null);
            if (isset($per[$mes])) db()->prepare('UPDATE calc_periodos SET config = ? WHERE mes = ?')->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE), $mes]);
            else db()->prepare('INSERT INTO calc_periodos (mes, status, config, iniciado_em, iniciado_por) VALUES (?, ?, ?, ?, ?)')->execute([$mes, 'aberto', json_encode($cfg, JSON_UNESCAPED_UNICODE), agora(), $uid]);
            calc_log_mes($mes, 'configurou', null, $uid);
            enviar(['ok' => true]);

        case 'calcMesFechar':
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês inválido.');
            if ($mes > date('Y-m')) falha('Não dá para fechar um mês que ainda não começou.');
            $per = calc_periodos(); if (($per[$mes]['status'] ?? '') === 'fechado') falha('O mês já está fechado.');
            if (isset($per[$mes])) db()->prepare("UPDATE calc_periodos SET status = 'fechado', fechado_em = ?, fechado_por = ? WHERE mes = ?")->execute([agora(), $uid, $mes]);
            else db()->prepare('INSERT INTO calc_periodos (mes, status, config, iniciado_em, iniciado_por, fechado_em, fechado_por) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$mes, 'fechado', json_encode(calc_cfg_de($mes, $per), JSON_UNESCAPED_UNICODE), agora(), $uid, agora(), $uid]);
            calc_log_mes($mes, 'fechou', texto($req['motivo'] ?? null, 500), $uid);
            enviar(['ok' => true]);

        case 'calcMesReabrir':
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês inválido.');
            $mot = trim((string)($req['motivo'] ?? '')); if (mb_strlen($mot) < 10) falha('Explique o motivo da reabertura (pelo menos 10 letras).');
            $per = calc_periodos(); if (($per[$mes]['status'] ?? '') !== 'fechado') falha('O mês não está fechado.');
            db()->prepare("UPDATE calc_periodos SET status = 'aberto', fechado_em = NULL, fechado_por = NULL WHERE mes = ?")->execute([$mes]);
            calc_log_mes($mes, 'reabriu', mb_substr($mot, 0, 500), $uid);
            enviar(['ok' => true]);

        case 'calcMesesImportar':
            // resumo dos meses passados (uma aba por mês): substitui o que já havia daquele mês
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $ms = is_array($req['meses'] ?? null) ? array_slice($req['meses'], 0, 36) : [];
            if (!$ms) falha('Nenhum mês para importar.');
            $pdo = db(); $pdo->beginTransaction(); $ok = [];
            $del = $pdo->prepare('DELETE FROM calc_meses WHERE mes = ?');
            $ins = $pdo->prepare('INSERT INTO calc_meses (mes, aba, dados, criado_em, criado_por) VALUES (?, ?, ?, ?, ?)');
            $fech = calc_fechados(); $travados = [];
            foreach ($ms as $m) {
                $mm = (string)($m['mes'] ?? ''); if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mm) || !is_array($m['dados'] ?? null)) continue;
                if (isset($fech[$mm])) { $travados[] = $mm; continue; }   // mês fechado: o resumo não muda
                $j = json_encode($m['dados'], JSON_UNESCAPED_UNICODE); if (strlen($j) > 2000000) continue;
                $del->execute([$mm]); $ins->execute([$mm, texto($m['aba'] ?? null, 100), $j, agora(), $uid]); $ok[] = $mm;
            }
            $pdo->commit();
            enviar(['meses' => $ok, 'fechados' => $travados]);

        case 'calcSalvar':
            if (!calc_ve($me)) falha('Sem acesso à Calculadora.', 403);
            $d = is_array($req['dados'] ?? null) ? $req['dados'] : [];
            $id = isset($req['id']) && $req['id'] ? (int)$req['id'] : null;
            $v = calc_limpar($d);
            if ($v['status'] === 'pago' && !calc_aprova($me)) $v['status'] = 'pago_aprovar';   // o Pago de quem atende vai para a aprovação do coordenador
            $pdo = db(); $fech = calc_fechados();
            calc_trava(calc_mes_c($v), $fech, 'lançar ou mover contratos');
            if ($id === null) {
                // lançado a partir de um ticket da Indicação: fica ligado a ele e aparece no histórico do ticket
                $ind = (int)($d['indicacao_id'] ?? 0);
                if ($ind) { $q = $pdo->prepare('SELECT * FROM calc_indicacoes WHERE id = ?'); $q->execute([$ind]); $tk = $q->fetch(); if (!$tk || !ind_pode_ver($me, $tk)) falha('Ticket da indicação não encontrado.', 404); }
                $novo = calc_inserir($v, $uid);
                if ($ind) { $pdo->prepare('UPDATE calc_contratos SET indicacao_id = ? WHERE id = ?')->execute([$ind, $novo]);
                    ind_evento($ind, $uid, 'contrato', 'Contrato lançado na Calculadora' . ($v['ade'] ? ' · ADE ' . $v['ade'] : '') . ($v['produto'] ? ' · ' . $v['produto'] : '') . ($v['banco'] ? ' · ' . $v['banco'] : '') . ($v['valor_calc'] !== null ? ' · calculadora R$ ' . number_format((float)$v['valor_calc'], 2, ',', '.') : '')); }
                enviar(['id' => $novo, 'status' => $v['status']]);
            }
            $s = $pdo->prepare('SELECT * FROM calc_contratos WHERE id = ?'); $s->execute([$id]); $antes = $s->fetch();
            if (!$antes) falha('Contrato não encontrado.', 404);
            if (!calc_meu($me, $antes)) falha('Este contrato não é seu.', 403);
            if ($antes['status'] === 'pago' && !calc_aprova($me)) falha('Este contrato já foi aprovado como Pago: só o coordenador de consignado altera.', 403);
            if ($antes['status'] === 'pago' && $v['status'] === 'pago_aprovar') $v['status'] = 'pago';
            calc_trava(calc_mes_c($antes), $fech, 'editar os contratos');
            if ($v['ade']) { $s = $pdo->prepare('SELECT id FROM calc_contratos WHERE ade = ? AND id <> ?'); $s->execute([$v['ade'], $id]); if ($s->fetchColumn()) falha('O ADE ' . $v['ade'] . ' já foi lançado em outro contrato.'); }
            $pdo->prepare('UPDATE calc_contratos SET ' . implode(' = ?, ', array_keys($v)) . ' = ?, atualizado_por = ?, atualizado_em = ? WHERE id = ?')->execute(array_merge(array_values($v), [$uid, agora(), $id]));
            $mud = []; $ant = [];
            foreach ($v as $k => $x) if ((string)($antes[$k] ?? '') !== (string)($x ?? '') && !(is_numeric($antes[$k] ?? null) && is_numeric($x) && (float)$antes[$k] === (float)$x)) { $mud[$k] = $x; $ant[$k] = $antes[$k]; }
            if ($v['status'] === 'pago' && $antes['status'] !== 'pago') $pdo->prepare('UPDATE calc_contratos SET aprovado_por = ?, aprovado_em = ? WHERE id = ?')->execute([$uid, agora(), $id]);
            if ($mud) calc_hist($id, 'editou', $ant, $mud, $uid);
            enviar(['id' => $id, 'status' => $v['status']]);

        case 'calcStatus':
            // muda o status de um ou vários contratos; o Pago de quem não aprova vai para "Pago · aguardando aprovação"
            if (!calc_ve($me)) falha('Sem acesso à Calculadora.', 403);
            $ids = array_values(array_unique(array_filter(array_map('intval', is_array($req['ids'] ?? null) ? $req['ids'] : []))));
            if (!$ids || count($ids) > 2000) falha('Escolha os contratos.');
            $st = (string)($req['status'] ?? '');
            if (!in_array($st, CALC_STATUS, true)) falha('Status inválido.');
            $data = (string)($req['data'] ?? '');
            if ($st === 'pago' && !calc_aprova($me)) $st = 'pago_aprovar';
            if (calc_e_pago($st) && !data_valida($data)) falha('Informe a data do pagamento.');
            $pdo = db(); $pdo->beginTransaction(); $n = 0; $antesPag = 0; $travados = 0; $semAcesso = 0; $fech = calc_fechados();
            $sel = $pdo->prepare('SELECT id, status, data_digitacao, data_pagamento, criado_por, indicacao_id FROM calc_contratos WHERE id = ?');
            $upd = $pdo->prepare('UPDATE calc_contratos SET status = ?, data_pagamento = ?, aprovado_por = ?, aprovado_em = ?, atualizado_por = ?, atualizado_em = ? WHERE id = ?');
            foreach ($ids as $i) {
                $sel->execute([$i]); $c = $sel->fetch(); if (!$c) continue;
                if (!calc_meu($me, $c) || ($c['status'] === 'pago' && !calc_aprova($me))) { $semAcesso++; continue; }   // o Pago aprovado só o coordenador muda
                $pag = calc_e_pago($st) ? $data : null;
                if (calc_e_pago($st) && $data < $c['data_digitacao']) { $antesPag++; continue; }
                // mês fechado: nada entra nele; o que está nele não muda, exceto o que ainda não estava pago e passa a pago num mês aberto
                $de = calc_mes_c($c); $para = calc_mes_c(['status' => $st, 'data_pagamento' => $pag, 'data_digitacao' => $c['data_digitacao']]);
                if (isset($fech[$para]) || (isset($fech[$de]) && !(!calc_e_pago($c['status']) && calc_e_pago($st)))) { $travados++; continue; }
                $upd->execute([$st, $pag, $st === 'pago' ? $uid : null, $st === 'pago' ? agora() : null, $uid, agora(), $i]); $n++;
                calc_hist($i, 'status', ['status' => $c['status'], 'data_pagamento' => $c['data_pagamento']], ['status' => $st, 'data_pagamento' => $pag], $uid);
            }
            $pdo->commit();
            enviar(['alterados' => $n, 'ignorados' => $antesPag, 'travados' => $travados, 'sem_acesso' => $semAcesso, 'status' => $st]);

        case 'calcAcompanhamento':
            // Calculadora › Acompanhamento (28/10/2026): os contratos em aberto de todos os meses (muitos demoram a ter o retorno do saldo)
            // e os finalizados de um período, com quantos dias estão em aberto e a última movimentação. Fera Consignado: só os dele.
            if (!calc_ve($me)) falha('Sem acesso à Calculadora.', 403);
            $de = data_valida((string)($req['de'] ?? '')) ? (string)$req['de'] : date('Y-m-d', strtotime('-60 days'));
            $ate = data_valida((string)($req['ate'] ?? '')) ? (string)$req['ate'] : date('Y-m-d');
            $pdo = db();
            $s = $pdo->prepare("SELECT * FROM calc_contratos WHERE status IN ('digitado', 'analise', 'pendente', 'saldo_retornado', 'pago_aprovar')
                OR (status NOT IN ('digitado', 'analise', 'pendente', 'saldo_retornado', 'pago_aprovar') AND COALESCE(data_pagamento, data_digitacao) BETWEEN ? AND ?) ORDER BY data_digitacao, id LIMIT 20000");   // finalizados: pela data do pagamento (pagos) ou da digitação
            $s->execute([$de, $ate]);
            $hoje = strtotime(date('Y-m-d')); $out = []; $tudo = calc_pode($me);
            foreach ($s->fetchAll() as $c) {
                if (!$tudo && !calc_meu($me, $c)) continue;
                $p = calc_publico($c);
                $p['dias'] = max(0, (int)round(($hoje - strtotime($c['data_digitacao'])) / 86400));
                $p['ultima_mov'] = str_replace(' ', 'T', (string)($c['atualizado_em'] ?: $c['criado_em']));
                $p['criado_por_nome'] = nome_pessoa($c['criado_por']);
                $out[] = $p;
            }
            enviar(['de' => $de, 'ate' => $ate, 'contratos' => $out, 'tudo' => $tudo, 'aprova' => calc_aprova($me)]);

        case 'calcTrocarAde':
            // o sistema do consignado trocou a ADE (ex.: portabilidade): troca só a ADE, sem digitar o contrato de novo; a anterior fica guardada
            if (!calc_ve($me)) falha('Sem acesso à Calculadora.', 403);
            $id = (int)($req['id'] ?? 0); $ade = texto($req['ade'] ?? null, 40);
            if (!$ade) falha('Informe a ADE nova.');
            $pdo = db(); $s = $pdo->prepare('SELECT * FROM calc_contratos WHERE id = ?'); $s->execute([$id]); $c = $s->fetch();
            if (!$c || !calc_meu($me, $c)) falha('Contrato não encontrado.', 404);
            if ($c['status'] === 'pago' && !calc_aprova($me)) falha('Este contrato já foi aprovado como Pago: só o coordenador de consignado altera.', 403);
            calc_trava(calc_mes_c($c), calc_fechados(), 'alterar contratos');
            if ((string)$c['ade'] === $ade) falha('A ADE é a mesma.');
            $s = $pdo->prepare('SELECT id FROM calc_contratos WHERE ade = ? AND id <> ?'); $s->execute([$ade, $id]); if ($s->fetchColumn()) falha('A ADE ' . $ade . ' já está em outro contrato.');
            $ant = array_values(array_filter(array_merge(explode(',', (string)$c['ades_anteriores']), [$c['ade']])));
            $pdo->prepare('UPDATE calc_contratos SET ade = ?, ades_anteriores = ?, atualizado_por = ?, atualizado_em = ? WHERE id = ?')->execute([$ade, mb_substr(implode(',', array_unique($ant)), 0, 400) ?: null, $uid, agora(), $id]);
            calc_hist($id, 'editou', ['ade' => $c['ade']], ['ade' => $ade], $uid);
            if ($c['indicacao_id']) ind_evento($c['indicacao_id'], $uid, 'contrato', 'ADE trocada pelo sistema do consignado: ' . ($c['ade'] ?: '—') . ' → ' . $ade);
            enviar(['ok' => true]);

        case 'calcAprovar':
            // o coordenador de consignado aprova os Pagos (passam a somar na Calculadora) ou devolve com o motivo (voltam para Análise)
            if (!calc_aprova($me)) falha('Só o coordenador de consignado aprova.', 403);
            $ids = array_values(array_unique(array_filter(array_map('intval', is_array($req['ids'] ?? null) ? $req['ids'] : []))));
            if (!$ids || count($ids) > 2000) falha('Escolha os contratos.');
            $ok = !empty($req['aprovar']); $mot = texto($req['motivo'] ?? null, 500);
            if (!$ok && mb_strlen((string)$mot) < 5) falha('Escreva o motivo da devolução (quem lançou vai ver).');
            $pdo = db(); $pdo->beginTransaction(); $n = 0; $fech = calc_fechados();
            $sel = $pdo->prepare('SELECT * FROM calc_contratos WHERE id = ?');
            foreach ($ids as $i) {
                $sel->execute([$i]); $c = $sel->fetch(); if (!$c || $c['status'] !== 'pago_aprovar') continue;
                if ($ok) { if (isset($fech[calc_mes_c($c)])) continue;
                    $pdo->prepare("UPDATE calc_contratos SET status = 'pago', aprovado_por = ?, aprovado_em = ?, atualizado_por = ?, atualizado_em = ? WHERE id = ?")->execute([$uid, agora(), $uid, agora(), $i]);
                    calc_hist($i, 'aprovou', ['status' => 'pago_aprovar'], ['status' => 'pago'], $uid);
                    if ($c['indicacao_id']) ind_evento($c['indicacao_id'], $uid, 'contrato', 'Pago aprovado pelo coordenador de consignado' . ($c['ade'] ? ' · ADE ' . $c['ade'] : '')); }
                else { $pdo->prepare("UPDATE calc_contratos SET status = 'analise', data_pagamento = NULL, atualizado_por = ?, atualizado_em = ? WHERE id = ?")->execute([$uid, agora(), $i]);
                    calc_hist($i, 'devolveu', ['status' => 'pago_aprovar', 'data_pagamento' => $c['data_pagamento']], ['status' => 'analise', 'motivo' => $mot], $uid);
                    if ($c['indicacao_id']) ind_evento($c['indicacao_id'], $uid, 'contrato', 'Pago devolvido pelo coordenador (voltou para Análise): ' . $mot); }
                $n++;
            }
            $pdo->commit();
            enviar(['alterados' => $n]);

        case 'calcExcluir':
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $id = (int)($req['id'] ?? 0);
            $s = db()->prepare('SELECT * FROM calc_contratos WHERE id = ?'); $s->execute([$id]); $c = $s->fetch();
            if (!$c) falha('Contrato não encontrado.', 404);
            calc_trava(calc_mes_c($c), calc_fechados(), 'excluir contratos');
            db()->prepare('DELETE FROM calc_contratos WHERE id = ?')->execute([$id]);
            calc_hist($id, 'excluiu', $c, null, $uid);
            enviar(['ok' => true]);

        case 'calcImportar':
            // várias linhas de uma vez (planilha do Sheets ou colado): o ADE que já existe fica de fora
            if (!calc_pode($me)) falha('Sem acesso à Calculadora.', 403);
            $linhas = is_array($req['linhas'] ?? null) ? array_slice($req['linhas'], 0, 3000) : [];
            if (!$linhas) falha('Nenhum contrato para importar.');
            $pdo = db(); $pdo->beginTransaction(); $novos = 0; $rep = []; $erros = [];
            foreach ($linhas as $i => $l) {
                if (!is_array($l)) continue;
                try { $v = calc_limpar($l);
                    if (!$v['ade'] && $v['cpf']) {   // sem ADE: o mesmo CPF, produto e valor no mesmo mês já lançado conta como repetido
                        $m0 = substr(calc_mes_c($v), 0, 7); $q = $pdo->prepare("SELECT 1 FROM calc_contratos WHERE cpf = ? AND COALESCE(produto, '') = ? AND COALESCE(valor_contrato, -1) = ? AND substr(CASE WHEN status IN " . CALC_PAGOS_SQL . " THEN data_pagamento ELSE data_digitacao END, 1, 7) = ?");
                        $q->execute([$v['cpf'], (string)$v['produto'], $v['valor_contrato'] ?? -1, $m0]); if ($q->fetchColumn()) { $rep[] = ''; continue; } }
                    calc_trava(calc_mes_c($v), $fechI ?? ($fechI = calc_fechados()), 'importar contratos'); calc_inserir($v, $uid); $novos++; }
                catch (ErroAgenda $e) { if (strpos($e->getMessage(), 'já foi lançado') !== false) $rep[] = $l['ade'] ?? ''; else $erros[] = ['linha' => texto((string)($l['_linha'] ?? $i + 1), 80), 'erro' => $e->getMessage()]; }
            }
            $pdo->commit();
            enviar(['novos' => $novos, 'repetidos' => count($rep), 'erros' => array_slice($erros, 0, 50), 'n_erros' => count($erros)]);

        case 'calcHistorico':
            if (!calc_ve($me)) falha('Sem acesso à Calculadora.', 403);
            if (!calc_pode($me)) { $q = db()->prepare('SELECT * FROM calc_contratos WHERE id = ?'); $q->execute([(int)($req['id'] ?? 0)]); $cc = $q->fetch(); if (!$cc || !calc_meu($me, $cc)) falha('Contrato não encontrado.', 404); }
            $s = db()->prepare('SELECT acao, antes, depois, usuario_id, em FROM calc_historico WHERE contrato_id = ? ORDER BY id DESC LIMIT 100'); $s->execute([(int)($req['id'] ?? 0)]);
            enviar(array_map(function ($h) { return ['acao' => $h['acao'], 'antes' => $h['antes'] ? json_decode($h['antes'], true) : null, 'depois' => $h['depois'] ? json_decode($h['depois'], true) : null, 'usuario' => nome_pessoa($h['usuario_id']), 'em' => $h['em']]; }, $s->fetchAll()));

        case 'salvarReconquistaBase':
            // base do DNA: só as adesões elegíveis; a mesma adesão é atualizada e quem saiu da base fica guardado (com os contatos), mas fora da lista
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master enviam a base da Reconquista.', 403);
            $linhas = is_array($req['linhas'] ?? null) ? array_values($req['linhas']) : [];
            if (!$linhas) falha('A base não tem adesões.');
            if (count($linhas) > 20000) falha('Base grande demais.');
            $t = function ($v, $n) { $v = trim((string)($v ?? '')); return $v === '' ? null : corta_txt($v, 0, $n); };
            $dt = function ($v) { $v = (string)($v ?? ''); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null; };
            $in = function ($v) { return is_numeric($v) ? (int)$v : null; };
            $pdo = db(); $agora = agora();
            if (($req['formato'] ?? '') === 'bi') {
                // banco ocupado (outra pessoa usando a Reconquista ao mesmo tempo): tenta de novo sozinho
                for ($tent = 1; ; $tent++) {
                    try { enviar(rq_gravar_base_bi($linhas, texto($req['arquivo'] ?? null, 150), $uid, $perfis)); }
                    catch (PDOException $e) {
                        if (db_em_transacao()) db()->rollBack();
                        $ocupado = in_array((string)$e->getCode(), ['40001', 'HY000'], true) && preg_match('/deadlock|lock wait/i', $e->getMessage());
                        if (!$ocupado || $tent >= 3) throw $e;
                        usleep(800000 * $tent);
                    }
                }
            }
            if (($req['formato'] ?? '') === 'nova') enviar(rq_gravar_base_nova($linhas, texto($req['arquivo'] ?? null, 150), $uid, $perfis));
            $existe = array_flip($pdo->query('SELECT adesao FROM reconquista')->fetchAll(PDO::FETCH_COLUMN));
            $ativasAntes = array_flip($pdo->query('SELECT adesao FROM reconquista WHERE ativo = 1')->fetchAll(PDO::FETCH_COLUMN));
            $snap = []; $porStatus = []; $naoEleg = 0;
            $campos = ['matricula', 'status', 'dt_saida', 'produto', 'situacao', 'franquia', 'consultor', 'dias_atraso', 'faixa', 'saidas', 'saldo', 'link', 'dt_promessa', 'elegivel'];
            $ins = $pdo->prepare('INSERT INTO reconquista (adesao, ' . implode(', ', $campos) . ', ativo, atualizado_em) VALUES (?' . str_repeat(', ?', count($campos)) . ', 1, ?)');
            $upd = $pdo->prepare('UPDATE reconquista SET ' . implode(' = ?, ', $campos) . ' = ?, ativo = 1, atualizado_em = ? WHERE adesao = ?');
            $novas = 0; $atual = 0; $vistas = [];
            $pdo->beginTransaction();
            $pdo->exec('UPDATE reconquista SET ativo = 0');
            foreach ($linhas as $l) {
                if (!is_array($l)) continue;
                $ad = preg_replace('/[^0-9A-Za-z\-]/', '', (string)($l['adesao'] ?? ''));
                if ($ad === '' || isset($vistas[$ad])) continue;
                $vistas[$ad] = 1;
                $link = $t($l['link'] ?? null, 500);
                if ($link !== null && !preg_match('#^https://#i', $link)) $link = null;   // só links https
                $v = [$t($l['matricula'] ?? null, 30), $t($l['status'] ?? null, 40), $dt($l['dt_saida'] ?? null), $t($l['produto'] ?? null, 60), $t($l['situacao'] ?? null, 40),
                    $t($l['franquia'] ?? null, 150), $t($l['consultor'] ?? null, 100), $in($l['dias_atraso'] ?? null), $t($l['faixa'] ?? null, 40), $in($l['saidas'] ?? null),
                    is_numeric($l['saldo'] ?? null) ? round((float)$l['saldo'], 2) : null, $link, $dt($l['dt_promessa'] ?? null), empty($l['nao_elegivel']) ? 1 : 0];
                if (isset($existe[$ad])) { $upd->execute(array_merge($v, [$agora, $ad])); $atual++; }
                else { $ins->execute(array_merge([$ad], $v, [$agora])); $novas++; }
                $snap[] = [$ad, json_encode(array_combine($campos, $v), JSON_UNESCAPED_UNICODE)];
                if ($v[13]) $porStatus[$v[1] ?? '—'] = ($porStatus[$v[1] ?? '—'] ?? 0) + 1; else $naoEleg++;
            }
            $sairam = count(array_diff_key($ativasAntes, $vistas));
            $novasNaLista = count(array_diff_key($vistas, $ativasAntes));
            $resumo = ['total' => count($snap) - $naoEleg, 'nao_elegiveis' => $naoEleg, 'status' => $porStatus, 'novas' => $novasNaLista, 'sairam' => $sairam];
            $pdo->prepare('INSERT INTO reconquista_envios (arquivo, linhas, resumo, criado_em, criado_por) VALUES (?, ?, ?, ?, ?)')->execute([texto($req['arquivo'] ?? null, 150), count($snap) - $naoEleg, json_encode($resumo, JSON_UNESCAPED_UNICODE), $agora, $uid]);
            $envioId = (int)$pdo->lastInsertId();
            $h = $pdo->prepare('INSERT INTO reconquista_historico (envio_id, adesao, dados) VALUES (?, ?, ?)');
            foreach ($snap as [$a1, $j1]) $h->execute([$envioId, $a1, $j1]);
            $pdo->commit();
            enviar(['novas' => $novasNaLista, 'atualizadas' => count($snap) - $novasNaLista, 'sairam' => $sairam]);

        case 'apagarUltimaBaseReconquista':
            // apaga a última base enviada e volta a lista para a base anterior (os contatos registrados não são apagados)
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master apagam a base da Reconquista.', 403);
            $pdo = db();
            $ult = $pdo->query('SELECT id, arquivo, criado_em, resumo FROM reconquista_envios ORDER BY id DESC LIMIT 1')->fetch();
            if (!$ult) falha('Não há base enviada para apagar.');
            if (strpos((string)$ult['resumo'], '"formato":"bi"') !== false) falha('A base do BI substitui a anterior, que não fica guardada. Para corrigir, envie de novo a base certa: os contatos e as fases continuam.');
            $ant = $pdo->prepare('SELECT id, arquivo, criado_em FROM reconquista_envios WHERE id < ? ORDER BY id DESC LIMIT 1');
            $ant->execute([(int)$ult['id']]); $ant = $ant->fetch();
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM reconquista_historico WHERE envio_id = ?')->execute([(int)$ult['id']]);
            $pdo->prepare('DELETE FROM reconquista_envios WHERE id = ?')->execute([(int)$ult['id']]);
            $pdo->exec('UPDATE reconquista SET ativo = 0');
            $volta = 0;
            if ($ant) {
                // a base nova soma às anteriores: voltam ativos os clientes desde a última base do formato antigo até a anterior
                $ini = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM reconquista_envios WHERE id <= ? AND resumo NOT LIKE '%\"formato\":\"nova\"%'"); $ini->execute([(int)$ant['id']]); $ini = (int)$ini->fetchColumn();
                $pdo->prepare('UPDATE reconquista SET ativo = 1 WHERE adesao IN (SELECT adesao FROM reconquista_historico WHERE envio_id >= ? AND envio_id <= ?)')->execute([$ini, (int)$ant['id']]);
                $s = $pdo->prepare('SELECT adesao, dados FROM reconquista_historico WHERE envio_id = ?'); $s->execute([(int)$ant['id']]);
                foreach ($s->fetchAll() as $r) {
                    $d = json_decode($r['dados'], true); if (!is_array($d)) continue;
                    // os campos do retrato (formato antigo ou base nova)
                    $cs = array_values(array_filter(array_keys($d), function ($c) { return preg_match('/^[a-z_]+$/', $c); }));
                    if (!$cs) continue;
                    $pdo->prepare('UPDATE reconquista SET ' . implode(' = ?, ', $cs) . ' = ?, ativo = 1 WHERE adesao = ?')->execute(array_merge(array_map(function ($c) use ($d) { return $d[$c]; }, $cs), [$r['adesao']]));
                    $volta++;
                }
            }
            $pdo->commit();
            enviar(['anterior' => $ant ? ['arquivo' => $ant['arquivo'], 'criado_em' => $ant['criado_em']] : null, 'adesoes' => $volta]);

        case 'reconquista':
            $escopo = rq_escopo($me);
            $pdo = db();
            rq_dividir_compartilhadas($perfis);   // as adesões novas das bases compartilhadas (Joy + franquia-mãe) recebem o lado delas
            $base = $pdo->query('SELECT * FROM reconquista WHERE ativo = 1 ORDER BY dt_saida DESC, adesao')->fetchAll();
            $ctx = rq_ctx($perfis);
            $metasMes = rq_metas()['mes']; $metasLojas = rq_metas_lojas($base, $ctx);   // com a base inteira (a proporção da Joy usa todos os clientes)
            // as que saíram da base mas têm contato, inserção manual ou estão nas promessas confirmadas: ficam guardadas e continuam contando
            // (marcadas "antiga": fora da lista de trabalho, mas em Viraram promessa, no Relatório e na meta)
            // checagem de promessas pelo BI: as adesões em Promessa / FDR e promessa / Reconquista na carteira do BI viram promessa aqui
            $biChk = rq_bi_check(); $biIt = $biChk['itens'] ?? [];
            $biEnt = rq_bi_entradas(); try { foreach ($pdo->query("SELECT adesao, MIN(em) AS em FROM rq_bi_eventos WHERE evento = 'entrou' GROUP BY adesao")->fetchAll() as $e) if (!isset($biEnt[(string)$e['adesao']])) $biEnt[(string)$e['adesao']] = $e['em']; } catch (Throwable $e) { }   // + as do histórico
            // promessas que já estavam validadas antes do histórico (03/11/2026): ficam com a data da promessa do BI (dt_promessa), e não com a data
            // da checagem em que o histórico começou (senão todas cairiam de uma vez no mês da atualização). As validadas depois: a data da checagem.
            $biPadrao = substr((string)($biChk['enviado_em'] ?? agora()), 0, 10);
            $biLegado = RQ_BI_DATA_INICIO;   // decisão de 03/11/2026: o que foi validado até hoje conta pela data da promessa; a partir de amanhã, pela data da checagem
            $biDe = function ($ad, $dtProm = null) use ($biEnt, $biPadrao, $biLegado) { $e = $biEnt[$ad] ?? null;
                if ($e === null || (string)$e < (string)$biLegado) return preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$dtProm) ? substr((string)$dtProm, 0, 10) : ($e !== null ? substr((string)$e, 0, 10) : $biPadrao);
                return substr((string)$e, 0, 10); };
            $biNovo = function ($ad) use ($biEnt, $biLegado) { $e = $biEnt[$ad] ?? null; return $e !== null && (string)$e >= (string)$biLegado ? 1 : 0; };   // validada a partir de 04/11/2026
            // validadas que saíram da carteira do BI depois (03/11/2026): continuam contando no mês em que entraram (bi_hist), sem mudar o status do DNA
            $biSaiu = [];
            foreach ($biEnt as $ad => $quando) if (!isset($biIt[$ad])) $biSaiu[(string)$ad] = ['PROMESSA', null];
            if ($biSaiu) foreach ($pdo->query("SELECT adesao, status_ant, em FROM rq_bi_eventos WHERE evento = 'saiu' ORDER BY em, id")->fetchAll() as $e) if (isset($biSaiu[(string)$e['adesao']])) $biSaiu[(string)$e['adesao']] = [$e['status_ant'] ?: 'PROMESSA', substr((string)$e['em'], 0, 10)];
            $biHistMarca = function (&$b) use ($biSaiu, $biDe, $biNovo) { $x = $biSaiu[(string)$b['adesao']] ?? null; if (!$x) return; $b['bi_check'] = $x[0]; $b['bi_hist'] = 1; $b['bi_saiu'] = $x[1]; $b['bi_entrou'] = $biDe((string)$b['adesao'], $b['dt_promessa'] ?? null); $b['bi_novo'] = $biNovo((string)$b['adesao']); };
            foreach ($base as &$b) { if (isset($biIt[$b['adesao']])) { $x = $biIt[$b['adesao']]; $b['bi_check'] = $x[0]; $b['bi_entrou'] = $biDe((string)$b['adesao'], $x[1] ?: ($b['dt_promessa'] ?? null)); $b['bi_novo'] = $biNovo((string)$b['adesao']); $b['status'] = 'PROMESSA'; if (!empty($x[1])) $b['dt_promessa'] = $x[1]; } else $biHistMarca($b); }
            unset($b);
            $conf = array_flip(array_merge(rq_promessas(), array_map('strval', array_keys($biIt)), array_map('strval', array_keys($biSaiu))));
            $temHist = array_flip(array_merge($pdo->query('SELECT DISTINCT adesao FROM reconquista_contatos')->fetchAll(PDO::FETCH_COLUMN), $pdo->query('SELECT DISTINCT adesao FROM reconquista_manuais WHERE adesao IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)));
            foreach ($pdo->query('SELECT * FROM reconquista WHERE ativo = 0')->fetchAll() as $x) if (isset($temHist[$x['adesao']]) || isset($conf[$x['adesao']])) { $x['antiga'] = 1; $biHistMarca($x); if (isset($biIt[$x['adesao']])) { $x['bi_check'] = $biIt[$x['adesao']][0]; $x['bi_entrou'] = $biDe((string)$x['adesao'], $biIt[$x['adesao']][1] ?: ($x['dt_promessa'] ?? null)); $x['bi_novo'] = $biNovo((string)$x['adesao']); $x['status'] = 'PROMESSA'; if (!empty($biIt[$x['adesao']][1])) $x['dt_promessa'] = $biIt[$x['adesao']][1]; } $base[] = $x; }
            if ($escopo !== null) $base = array_values(array_filter($base, function ($b) use ($escopo, $ctx) { return rq_no_escopo($escopo, $b, $ctx); }));   // regional/supervisor: as lojas dele; fera: as dele (+ as sem dono da base compartilhada)
            foreach ($base as &$b) { $b['responsavel_id'] = $b['responsavel_id'] === null ? null : (int)$b['responsavel_id']; $b['lojas'] = rq_lojas_adesao($b, $ctx); }
            unset($b);
            // feras de cada loja que a pessoa enxerga (para dividir e para escolher o responsável)
            $ferasLoja = [];
            $lojasVis = $escopo === null ? null : array_flip($escopo['lojas']);
            foreach ($perfis as $p) {
                if (!(int)$p['ativo'] || !in_array($p['nivel'], rq_pode_dividir($me) ? rq_niveis_alvo() : ['consultor', 'estagiario'], true)) continue;
                if ($p['nivel'] === 'regional') { $ferasLoja[] = ['id' => (int)$p['id'], 'nome' => $p['nome'], 'nivel' => 'regional', 'loja_id' => null, 'visao' => true]; continue; }
                $lj = loja_de((int)$p['id'], $perfis);
                if (!$lj) continue;
                if (!rq_pode_dividir($me)) { if ((int)$p['id'] !== $uid) continue; }
                elseif ($lojasVis !== null && !isset($lojasVis[$lj])) continue;
                $ferasLoja[] = ['id' => (int)$p['id'], 'nome' => $p['nome'], 'nivel' => $p['nivel'], 'loja_id' => $lj, 'visao' => true];
            }
            // + quem é responsável por alguma adesão visível (ex.: fera da Joy numa base compartilhada), para aparecer o nome
            $jaTem = array_flip(array_column($ferasLoja, 'id')); $respVis = array_flip(array_filter(array_column($base, 'responsavel_id'), function ($v) { return $v !== null; }));
            foreach ($perfis as $p) if (isset($respVis[(int)$p['id']]) && !isset($jaTem[(int)$p['id']])) $ferasLoja[] = ['id' => (int)$p['id'], 'nome' => $p['nome'], 'nivel' => $p['nivel'], 'loja_id' => loja_de((int)$p['id'], $perfis), 'visao' => false];
            // lojas satélite (Joy) encontradas no cadastro: para conferência
            $satelites = [];
            $nomeLoja = array_column($ctx['lojas'], 'nome', 'id');
            foreach ($ctx['sats'] as $sat) $satelites[] = ['loja_id' => $sat['loja_id'], 'loja' => $sat['loja_id'] ? ($nomeLoja[$sat['loja_id']] ?? null) : null, 'mae' => $sat['mae'], 'modo' => $sat['modo'], 'chave' => $sat['chave'], 'nome' => $sat['nome']];
            foreach ($base as &$b) { if (!empty($b['bi'])) $b['bi'] = json_decode($b['bi'], true); foreach (['dias_atraso', 'saidas', 'ativo', 'livre', 'antiga'] as $k) if (isset($b[$k]) && $b[$k] !== null) $b[$k] = (int)$b[$k]; foreach (['saldo', 'pmt', 'liberado'] as $k) if (isset($b[$k]) && $b[$k] !== null) $b[$k] = (float)$b[$k]; $b['elegivel'] = $b['elegivel'] === null ? 1 : (int)$b['elegivel']; }
            unset($b);
            $cont = $pdo->query('SELECT c.* FROM reconquista_contatos c ORDER BY c.data_contato, c.id')->fetchAll();
            $vis = array_flip(array_column($base, 'adesao')); $cont = array_values(array_filter($cont, function ($c) use ($vis) { return isset($vis[$c['adesao']]); }));
            foreach ($cont as &$c) { $c['id'] = (int)$c['id']; $c['autor_id'] = $c['autor_id'] === null ? null : (int)$c['autor_id']; }
            unset($c);
            $env = $pdo->query('SELECT arquivo, linhas, criado_em FROM reconquista_envios ORDER BY id DESC LIMIT 1')->fetch();
            // evolução das bases (só superintendente e Master: os números são da empresa toda)
            $envios = [];
            if ($escopo === null) foreach ($pdo->query('SELECT id, arquivo, linhas, resumo, criado_em FROM reconquista_envios ORDER BY id DESC LIMIT 40')->fetchAll() as $e)
                $envios[] = ['id' => (int)$e['id'], 'arquivo' => $e['arquivo'], 'linhas' => (int)$e['linhas'], 'resumo' => $e['resumo'] ? json_decode($e['resumo'], true) : null, 'criado_em' => $e['criado_em']];
            // cliente de cada adesão pela Base DNA: a adesão é o número da proposta (ADE); se não achar, pela matrícula
            $porProp = []; $porMat = [];
            $lote = function ($sql, $vals) use ($pdo) { $out = []; foreach (array_chunk(array_values(array_unique(array_filter($vals))), 500) as $ch) { $s = $pdo->prepare(sprintf($sql, implode(',', array_fill(0, count($ch), '?')))); $s->execute($ch); $out = array_merge($out, $s->fetchAll()); } return $out; };
            foreach ($lote('SELECT proposta, cliente, cpf, matricula, data_implantacao FROM dna_base WHERE proposta IN (%s)', array_column($base, 'adesao')) as $r) $porProp[$r['proposta']] = $r;
            foreach ($lote('SELECT proposta, cliente, cpf, matricula, data_implantacao FROM dna_base WHERE matricula IN (%s) ORDER BY data_implantacao', array_column($base, 'matricula')) as $r) $porMat[$r['matricula']] = $r;   // fica a mais recente
            $cpfs = [];
            foreach ($base as &$b) {
                $r = $porProp[$b['adesao']] ?? ($b['matricula'] !== null ? ($porMat[$b['matricula']] ?? null) : null);
                $cpfProprio = $b['cpf'] ?? null;   // base nova: o CPF vem na própria base
                $b['cliente'] = $r['cliente'] ?? null; $b['cpf'] = $cpfProprio ?: ($r['cpf'] ?? null); $b['achado'] = $r ? (isset($porProp[$b['adesao']]) ? 'ade' : 'matricula') : ($cpfProprio ? 'cpf' : null);
                if ($b['cpf']) $cpfs[] = $b['cpf'];
            }
            unset($b);
            // base nova: o nome do cliente vem do cadastro único (carteira) ou da Base DNA, pelo CPF
            $nomeCpf = [];
            foreach ($lote('SELECT cpf, cliente FROM dna_base WHERE cpf IN (%s) ORDER BY data_implantacao', $cpfs) as $r) if ($r['cliente']) $nomeCpf[$r['cpf']] = $r['cliente'];
            foreach ($lote('SELECT cpf, nome_cliente FROM carteira WHERE cpf IN (%s)', $cpfs) as $r) if ($r['nome_cliente']) $nomeCpf[$r['cpf']] = $r['nome_cliente'];
            foreach ($base as &$b) if (!$b['cliente'] && $b['cpf'] && isset($nomeCpf[$b['cpf']])) $b['cliente'] = $nomeCpf[$b['cpf']];
            unset($b);
            // telefone: da carteira da empresa ou do último contato na Agenda com esse CPF
            $tel = [];
            foreach ($lote('SELECT cpf, telefone FROM acionamentos WHERE cpf IN (%s) AND telefone IS NOT NULL AND telefone <> \'\' ORDER BY data_contato, id', $cpfs) as $r) $tel[$r['cpf']] = $r['telefone'];
            // o cadastro único (carteira) tem o telefone mais recente de todas as abas: vale primeiro
            foreach ($lote('SELECT cpf, telefone1, telefone2, telefone3 FROM carteira WHERE cpf IN (%s)', $cpfs) as $r) { $t = $r['telefone1'] ?: ($r['telefone2'] ?: $r['telefone3']); if ($t) $tel[$r['cpf']] = $t; }
            // cliente que já está nas fases da Agenda: fase atual, último contato e fera (pelo CPF)
            $ag = [];
            foreach (array_chunk(array_values(array_unique($cpfs)), 300) as $ch) {
                $s = $pdo->prepare('SELECT t.cpf, t.fase, t.data_contato, t.resultado, t.consultor_id, t.perdido, t.nome_cliente FROM (' . SQL_FASE . ' WHERE a.cpf IN (' . implode(',', array_fill(0, count($ch), '?')) . ')) t ORDER BY t.data_contato, t.id');
                $s->execute($ch);
                foreach ($s->fetchAll() as $r) $ag[$r['cpf']] = ['fase' => (int)$r['fase'], 'data' => $r['data_contato'], 'resultado' => $r['resultado'], 'consultor_id' => (int)$r['consultor_id'], 'perdido' => $r['perdido'] !== null, 'nome' => $r['nome_cliente']];   // fica o último contato
            }
            if ($ag) { $nomes = $pdo->query('SELECT id, nome FROM perfis')->fetchAll(PDO::FETCH_KEY_PAIR); foreach ($ag as &$g) $g['consultor'] = $nomes[$g['consultor_id']] ?? null; unset($g); }
            // telefone informado no contato da Reconquista (o mais recente) vale primeiro; depois carteira e Agenda
            $telRq = [];
            foreach ($cont as $c) if (!empty($c['telefone'])) $telRq[$c['adesao']] = $c['telefone'];   // $cont está em ordem de data: fica o último
            // refins e oportunidades perdidas do mesmo CPF (só o resumo: quantos, a data e o tipo/motivo)
            $rfs = []; foreach ($lote('SELECT cpf, data_contrato, data_refin, consultor_id FROM refins WHERE cpf IN (%s) ORDER BY data_contrato', $cpfs) as $r) { $x = $rfs[$r['cpf']] ?? ['n' => 0]; $x['n']++; $x['contrato'] = $r['data_contrato']; $x['refin'] = $r['data_refin']; $x['consultor_id'] = (string)$r['consultor_id']; $rfs[$r['cpf']] = $x; }
            $ops = []; foreach ($lote('SELECT cpf, tipo, motivo, data_insercao, valor FROM oportunidades WHERE cpf IN (%s) ORDER BY data_insercao, id', $cpfs) as $r) { $x = $ops[$r['cpf']] ?? ['n' => 0]; $x['n']++; $x['tipo'] = $r['tipo']; $x['motivo'] = $r['motivo']; $x['data'] = $r['data_insercao']; $x['valor'] = $r['valor'] === null ? null : (float)$r['valor']; $ops[$r['cpf']] = $x; }
            foreach ($base as &$b) { $fone1 = !empty($b['telefones']) ? trim(explode('/', $b['telefones'])[0]) : null;
                $b['telefone'] = $telRq[$b['adesao']] ?? ($b['cpf'] ? ($tel[$b['cpf']] ?? $fone1) : $fone1); $b['agenda'] = $b['cpf'] ? ($ag[$b['cpf']] ?? null) : null; $b['refin'] = $b['cpf'] ? ($rfs[$b['cpf']] ?? null) : null; $b['oport'] = $b['cpf'] ? ($ops[$b['cpf']] ?? null) : null; }
            unset($b);
            // ids como texto, igual ao resto do site (perfis e lojas chegam na tela com id em texto)
            $sid = function ($v) { return $v === null ? null : (string)$v; };
            foreach ($base as &$b) { $b['responsavel_id'] = $sid($b['responsavel_id']); $b['lojas'] = array_map('strval', $b['lojas']); if ($b['agenda']) $b['agenda']['consultor_id'] = (string)$b['agenda']['consultor_id']; }
            unset($b);
            // contato feito por alguém de uma loja fora da visão (ex.: cliente pego por outra regional): aparece, mas não entra nos números do relatório
            foreach ($cont as &$c) { $c['so_info'] = $escopo !== null && !isset($escopo['fera']) && $c['autor_id'] !== null && (int)$c['autor_id'] !== $uid && !empty($ctx['lojaPessoa'][(int)$c['autor_id']]) && !in_array($ctx['lojaPessoa'][(int)$c['autor_id']], $escopo['lojas'], true); $c['autor_id'] = $sid($c['autor_id']); }
            unset($c);
            foreach ($ferasLoja as &$f) { $f['id'] = (string)$f['id']; $f['loja_id'] = (string)$f['loja_id']; }
            unset($f);
            foreach ($satelites as &$x) $x['loja_id'] = $sid($x['loja_id']);
            unset($x);
 // inserções manuais (fora da base) que a pessoa enxerga: tudo (superintendente e Master); as das lojas dela (regional e supervisor); as dela (fera)
            $man = []; $adVis = array_flip(array_column($base, 'adesao'));
            foreach ($pdo->query('SELECT * FROM reconquista_manuais ORDER BY data_contato DESC, id DESC')->fetchAll() as $m) {
                if ($escopo !== null) {
                    if (isset($escopo['fera'])) { if ((int)$m['autor_id'] !== $escopo['fera']) continue; }
                    // regional e supervisor: as das lojas deles e as ligadas a uma adesão que eles enxergam (ex.: cliente da loja deles pego por alguém de outra regional)
                    else if ((int)$m['autor_id'] !== $uid && !in_array((int)$m['loja_id'], $escopo['lojas'], true) && !($m['adesao'] && isset($adVis[$m['adesao']]))) continue;
                }
                // só para informação: aparece porque o cliente era de uma loja que a pessoa enxerga, mas quem inseriu é de outra loja (conta para a loja de quem inseriu)
                $soInfo = $escopo !== null && !isset($escopo['fera']) && (int)$m['autor_id'] !== $uid && $m['loja_id'] !== null && !in_array((int)$m['loja_id'], $escopo['lojas'], true);
                $man[] = ['id' => (int)$m['id'], 'cpf' => $m['cpf'], 'nome_cliente' => $m['nome_cliente'], 'telefone' => $m['telefone'], 'data_contato' => $m['data_contato'], 'protocolo' => $m['protocolo'],
                    'observacao' => $m['observacao'], 'autor_id' => (string)$m['autor_id'], 'autor_nome' => (function ($id) use ($perfis) { foreach ($perfis as $p) if ((int)$p['id'] === (int)$id) return $p['nome']; return null; })($m['autor_id']), 'loja_id' => $m['loja_id'] === null ? null : (string)$m['loja_id'], 'adesao' => $m['adesao'],
                    'de_responsavel_id' => $m['de_responsavel_id'] === null ? null : (string)$m['de_responsavel_id'], 'criado_em' => $m['criado_em'], 'so_info' => $soInfo];
            }
            // "Repetidos": clientes da última base enviada (sem reconquista nela), por adesão e CPF; vai só o que a pessoa já enxerga
            // (as adesões dela e os CPFs das adesões e das inserções manuais dela), para comparar com o que virou promessa
            $ultima = null;
            $ultEnv = $escopo === null ? $pdo->query('SELECT id, arquivo, criado_em FROM reconquista_envios ORDER BY id DESC LIMIT 1')->fetch() : null;   // Repetidos: só superintendente e Master
            if ($ultEnv) {
                $cpfVis = array_flip(array_filter(array_merge(array_column($base, 'cpf'), array_column($man, 'cpf'))));
                $uAds = []; $uCpfs = [];
                $s = $pdo->prepare('SELECT h.adesao, h.dados, r.cpf rcpf, d.cpf dcpf FROM reconquista_historico h LEFT JOIN reconquista r ON r.adesao = h.adesao LEFT JOIN dna_base d ON d.proposta = h.adesao WHERE h.envio_id = ?');
                $s->execute([(int)$ultEnv['id']]);
                foreach ($s->fetchAll() as $x) {
                    $dd = json_decode($x['dados'], true);
                    if (is_array($dd) && isset($dd['status']) && !in_array(strtoupper((string)$dd['status']), ['SEM RECONQUISTA', 'FDR'], true)) continue;   // na base já como Promessa/Efetivada: não é repetido
                    if (isset($adVis[$x['adesao']])) $uAds[$x['adesao']] = 1;
                    $c = (is_array($dd) && !empty($dd['cpf'])) ? $dd['cpf'] : ($x['rcpf'] ?: $x['dcpf']);
                    if ($c && isset($cpfVis[$c])) $uCpfs[$c] = 1;
                }
                $ultima = ['arquivo' => $ultEnv['arquivo'], 'criado_em' => $ultEnv['criado_em'], 'adesoes' => array_map('strval', array_keys($uAds)), 'cpfs' => array_map('strval', array_keys($uCpfs))];
            }
            $biHist = []; foreach ($biIt + $biSaiu as $ad => $x) { $d = $biDe((string)$ad, $biIt[$ad][1] ?? null); $biHist[$d] = ($biHist[$d] ?? 0) + 1; } krsort($biHist);
            enviar(['bi_check' => $biChk ? ['enviado_em' => $biChk['enviado_em'] ?? null, 'arquivo' => $biChk['arquivo'] ?? null, 'mes' => $biChk['mes'] ?? null, 'n' => count($biIt), 'historico' => array_slice($biHist, 0, 60, true)] : null,
                'ultima_base' => $ultima, 'promessas_conf' => array_values(array_unique(array_merge(rq_promessas(), array_map('strval', array_keys($biIt)), array_map('strval', array_keys($biSaiu))))), 'metas' => ['mes' => $metasMes, 'lojas' => $metasLojas, 'franquias' => $escopo === null ? rq_metas()['metas'] : null], 'manuais' => $man, 'base' => $base, 'contatos' => $cont, 'envio' => $env ?: null, 'envios' => $envios, 'feras' => $ferasLoja, 'pode_dividir' => rq_pode_dividir($me), 'transferir_para' => rq_niveis_alvo(), 'satelites' => $escopo === null ? $satelites : [], 'lojas' => array_map(function ($l) use ($perfis) { $r = null; foreach ($perfis as $p) if ($l['regional_id'] !== null && (int)$p['id'] === (int)$l['regional_id']) { $r = $p; break; }
                return ['id' => (string)$l['id'], 'nome' => $l['nome'], 'regional_id' => $r ? (string)$r['id'] : null, 'regional' => $r ? (!empty($r['codigo']) ? $r['codigo'] . ' · ' . $r['nome'] : $r['nome']) : null]; }, $ctx['lojas'])]);

        case 'rqBiHistorico':
            // histórico do "Checar promessas (BI)": as checagens (evolução) e, com id, o que entrou / saiu / mudou naquela checagem
            // com adesao: a linha do tempo daquela adesão. Superintendente, Master e coordenadora da qualidade.
            if (nivel_n($me['nivel']) < nivel_n('superintendente') && $me['nivel'] !== 'qualidade') falha('Sem permissão para o histórico das promessas.', 403);
            $pdo = db();
            $info = function ($ads) use ($pdo) { $out = []; if (!$ads) return $out;
                foreach (array_chunk(array_values(array_unique($ads)), 500) as $ch) { $ph = implode(',', array_fill(0, count($ch), '?'));
                    $s2 = $pdo->prepare("SELECT adesao, cpf, franquia, consultor, status, ativo FROM reconquista WHERE adesao IN ($ph)"); $s2->execute($ch);
                    foreach ($s2->fetchAll() as $r) $out[(string)$r['adesao']] = ['cpf' => $r['cpf'], 'franquia' => $r['franquia'], 'consultor' => $r['consultor'], 'status_dna' => $r['status'], 'na_base' => (int)$r['ativo'] === 1]; }
                return $out; };
            if (!empty($req['adesao'])) {
                $ad = preg_replace('/\D/', '', (string)$req['adesao']);
                $s2 = $pdo->prepare('SELECT evento, status, status_ant, em FROM rq_bi_eventos WHERE adesao = ? ORDER BY em, id'); $s2->execute([$ad]);
                enviar(['adesao' => $ad, 'eventos' => $s2->fetchAll(), 'info' => $info([$ad])[$ad] ?? null]);
            }
            if (!empty($req['id']) || !empty($req['tudo'])) {
                if (!empty($req['tudo'])) { $s2 = $pdo->query('SELECT e.checagem_id, e.adesao, e.evento, e.status, e.status_ant, e.em FROM rq_bi_eventos e ORDER BY e.em DESC, e.id DESC LIMIT 50000'); }
                else { $s2 = $pdo->prepare('SELECT checagem_id, adesao, evento, status, status_ant, em FROM rq_bi_eventos WHERE checagem_id = ? ORDER BY evento, adesao'); $s2->execute([(int)$req['id']]); }
                $evs = $s2->fetchAll(); $inf = $info(array_column($evs, 'adesao'));
                foreach ($evs as &$e) $e += $inf[(string)$e['adesao']] ?? [];
                unset($e);
                enviar(['eventos' => $evs]);
            }
            $cs = $pdo->query('SELECT c.*, p.nome AS por_nome FROM rq_bi_checagens c LEFT JOIN perfis p ON p.id = c.por ORDER BY c.em DESC, c.id DESC LIMIT 400')->fetchAll();
            enviar(['checagens' => $cs]);

        case 'salvarRqBiCheck':
            // carteira do BI (todos os contratos): marca as adesões que estão em Promessa / FDR e promessa / Reconquista no mês mais recente
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master enviam a checagem de promessas.', 403);
            $f = $_FILES['arquivo'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) falha(in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Arquivo maior do que o servidor aceita.' : 'A planilha não chegou ao servidor.');
            if (!preg_match('/\.xlsx$/i', (string)($f['name'] ?? ''))) falha('Envie a planilha .xlsx exportada do BI.');
            @set_time_limit(300); @ini_set('memory_limit', '512M');
            $lido = rq_bi_check_ler($f['tmp_name']);
            $antes = rq_bi_check();
            $val = ['enviado_em' => agora(), 'arquivo' => texto($f['name'] ?? null, 150), 'mes' => $lido['mes'], 'linhas' => $lido['linhas'], 'itens' => $lido['itens']];
            // data em que cada promessa entrou: a checagem em que apareceu (as que já estavam na anterior ficam com a data de entrada delas;
            // a que tinha saído e voltou entra de novo, com a data de hoje)
            $ent = rq_bi_entradas(); $entNovas = 0; $entAntes = (string)($antes['enviado_em'] ?? '');
            $itAntes = $antes['itens'] ?? [];
            $entOrig = $ent;   // as datas de entrada de antes desta checagem (para o ponto de partida do histórico)
            if ($antes && !$ent) foreach ($itAntes as $ad => $x) $ent[(string)$ad] = $entAntes;
            foreach ($lido['itens'] as $ad => $x) if (!isset($ent[(string)$ad])) { $ent[(string)$ad] = $val['enviado_em']; $entNovas++; }   // a data de entrada é a primeira validação e não muda mais (mesmo se sair e voltar)
            $pdo = db(); $pdo->beginTransaction();
            // histórico (03/11/2026): a checagem e o que entrou, saiu ou mudou de status em relação à anterior
            $insE = $pdo->prepare('INSERT INTO rq_bi_eventos (checagem_id, adesao, evento, status, status_ant, em) VALUES (?, ?, ?, ?, ?, ?)');
            $insC = $pdo->prepare('INSERT INTO rq_bi_checagens (em, arquivo, mes, linhas, total, entraram, sairam, mudaram, por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            if ($antes && !(int)$pdo->query('SELECT COUNT(*) FROM rq_bi_checagens')->fetchColumn()) {   // a checagem de antes desta versão vira o ponto de partida
                $insC->execute([$entAntes ?: agora(), $antes['arquivo'] ?? null, $antes['mes'] ?? null, $antes['linhas'] ?? null, count($itAntes), count($itAntes), 0, 0, null]); $c0 = (int)$pdo->lastInsertId();
                foreach ($itAntes as $ad => $x) $insE->execute([$c0, (string)$ad, 'entrou', $x[0] ?? null, null, ($entOrig[(string)$ad] ?? '') ?: ($entAntes ?: agora())]);
            }
            $evs = [];
            foreach ($lido['itens'] as $ad => $x) { if (!isset($itAntes[$ad])) $evs[] = [(string)$ad, 'entrou', $x[0], null]; elseif (($itAntes[$ad][0] ?? '') !== $x[0]) $evs[] = [(string)$ad, 'mudou', $x[0], $itAntes[$ad][0] ?? null]; }
            foreach ($itAntes as $ad => $x) if (!isset($lido['itens'][$ad])) $evs[] = [(string)$ad, 'saiu', null, $x[0] ?? null];   // saiu: fica no histórico e continua contando no mês em que entrou
            $cnt = array_count_values(array_column($evs, 1));
            $insC->execute([$val['enviado_em'], $val['arquivo'], $lido['mes'], $lido['linhas'], count($lido['itens']), $cnt['entrou'] ?? 0, $cnt['saiu'] ?? 0, $cnt['mudou'] ?? 0, $uid]); $cId = (int)$pdo->lastInsertId();
            foreach ($evs as $e) $insE->execute([$cId, $e[0], $e[1], $e[2], $e[3], $val['enviado_em']]);
            $pdo->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['rq_bi_entradas']);
            $pdo->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['rq_bi_entradas', json_encode($ent)]);
            $pdo->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['rq_bi_check']);
            $pdo->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['rq_bi_check', json_encode($val, JSON_UNESCAPED_UNICODE)]);
            $pdo->commit();
            // quantas da lista de agora mudaram: FDR que viraram promessa e sem reconquista que viraram promessa
            $ativos = []; $cpfDe = []; foreach ($pdo->query("SELECT adesao, status, cpf FROM reconquista WHERE ativo = 1")->fetchAll() as $x) { $ativos[$x['adesao']] = mb_strtoupper((string)$x['status']); if ($x['cpf']) $cpfDe[$x['adesao']] = (string)$x['cpf']; }
            // as que já foram inseridas à mão (pela adesão ou pelo CPF) não contam de novo: a checagem só valida a inserção manual (28/10/2026)
            $manAd = []; $manCpf = []; $validadas = [];
            foreach ($pdo->query('SELECT id, adesao, cpf FROM reconquista_manuais')->fetchAll() as $m) { if ($m['adesao']) $manAd[(string)$m['adesao']][] = (int)$m['id']; if ($m['cpf']) $manCpf[(string)$m['cpf']][] = (int)$m['id']; }
            $fdr = 0; $sem = 0;
            foreach ($lido['itens'] as $ad => $x) {
                $ids = array_merge($manAd[(string)$ad] ?? [], isset($cpfDe[$ad]) ? ($manCpf[$cpfDe[$ad]] ?? []) : []);
                if ($ids) { foreach ($ids as $i) $validadas[$i] = 1; continue; }
                if (isset($ativos[$ad])) { if ($ativos[$ad] === 'FDR') $fdr++; else $sem++; }
            }
            $novas = $antes ? count(array_diff_key($lido['itens'], $antes['itens'] ?? [])) : count($lido['itens']);
            enviar(['mes' => $lido['mes'], 'linhas' => $lido['linhas'], 'promessas' => count($lido['itens']), 'entraram_hoje' => $entNovas, 'sairam_hoje' => $cnt['saiu'] ?? 0, 'mudaram_hoje' => $cnt['mudou'] ?? 0, 'validado_em' => str_replace(' ', 'T', $val['enviado_em']), 'fdr_viraram' => $fdr, 'sem_rq_viraram' => $sem, 'novas' => $novas, 'manuais_validadas' => count($validadas),
                'por_status' => array_count_values(array_map(function ($x) { return $x[0]; }, $lido['itens']))]);

        case 'reconquistaAtribuir':
            // escolhe (ou tira) o responsável de uma ou mais adesões
            if (!rq_pode_dividir($me)) falha('Só o supervisor (ou um superior) escolhe o responsável.', 403);
            $escopo = rq_escopo($me);
            $ads = array_slice(array_values(array_filter(array_map('strval', is_array($req['adesoes'] ?? null) ? $req['adesoes'] : []))), 0, 2000);
            if (!$ads) falha('Nenhuma adesão.');
            $fid = isset($req['responsavel_id']) && $req['responsavel_id'] !== null && $req['responsavel_id'] !== '' ? (int)$req['responsavel_id'] : null;
            $ljFera = null; $ctx = rq_ctx($perfis);
            if ($fid !== null) {
                $p = null; foreach ($perfis as $x) if ((int)$x['id'] === $fid) $p = $x;
                if (!$p || !(int)$p['ativo'] || !in_array($p['nivel'], rq_niveis_alvo(), true))
                    falha(RQ_NIVEL_MINIMO === 'regional' ? 'Enquanto a Reconquista não está liberada para supervisores e feras, só dá para transferir para um regional.' : 'Escolha um consultor, estagiário ou supervisor ativo.');
                // regional: qualquer regional; supervisor: alguém da loja dele; regional: das lojas da regional; superintendente e Master: de qualquer loja
                if ($p['nivel'] !== 'regional') {
                    $ljFera = loja_de($fid, $perfis);
                    if (!$ljFera || ($escopo !== null && !in_array($ljFera, $escopo['lojas'], true))) falha($p['nome'] . ' é de uma loja fora da sua visão.', 403);
                }
            }
            $pdo = db(); $s = $pdo->prepare('SELECT franquia, consultor, responsavel_id, loja_split, loja_fixa, livre FROM reconquista WHERE adesao = ?'); $upd = $pdo->prepare('UPDATE reconquista SET responsavel_id = ?, atribuido_em = ? WHERE adesao = ?');
            $pdo->beginTransaction(); $n = 0;
            foreach ($ads as $ad) {
                $s->execute([$ad]); $fr = $s->fetch();
                if (!$fr || !rq_no_escopo($escopo, $fr, $ctx)) continue;
                $upd->execute([$fid, $fid === null ? null : agora(), $ad]); $n++;
                // base dividida (Joy + franquia-mãe): transferida para alguém do outro lado, a adesão passa para esse lado
                if ($ljFera !== null) { $cod = codigo_franquia((string)$fr['franquia']);
                    foreach ($ctx['sats'] as $sat) if ($sat['modo'] === 'compartilhada' && $sat['loja_id'] && $sat['mae'] === $cod) {
                        $lado = $ljFera === (int)$sat['loja_id'] ? (int)$sat['loja_id'] : (in_array($ljFera, $ctx['porCod'][$cod] ?? [], true) ? 0 : null);
                        if ($lado !== null) $pdo->prepare('UPDATE reconquista SET loja_split = ? WHERE adesao = ?')->execute([$lado, $ad]);
                    } }
            }
            $pdo->commit();
            if (!$n) falha('Nenhuma adesão foi alterada.');
            enviar(['alteradas' => $n]);

        /* ---------------- Base DNA (Extração) ---------------- */
        case 'salvarBaseDna':
            // envio manual: o CSV do relatório completo de Propostas Digitadas baixado do DNA
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master enviam a Base DNA.', 403);
            @set_time_limit(120);
            $ls = dna_ler_base((string)($req['csv'] ?? ''));
            if (!$ls) falha('O arquivo não tem propostas.');
            $datas = array_filter(array_column($ls, 1));
            base_dna_gravar($ls, $datas ? min($datas) : null, $datas ? max($datas) : null, 'Arquivo: ' . texto($req['arquivo'] ?? null, 50), $uid);
            enviar(['propostas' => count($ls)]);

        case 'baseDnaResumo':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $pdo = db();
            $r = $pdo->query('SELECT COUNT(*) AS n, COUNT(DISTINCT cpf) AS cpfs, MIN(data_implantacao) AS de, MAX(data_implantacao) AS ate FROM dna_base')->fetch();
            $env = $pdo->query('SELECT de, ate, linhas, origem, criado_em FROM dna_base_envios ORDER BY id DESC LIMIT 12')->fetchAll();
            $anos = $pdo->query('SELECT SUBSTR(data_implantacao, 1, 4) AS ano, COUNT(*) AS n FROM dna_base GROUP BY SUBSTR(data_implantacao, 1, 4) ORDER BY ano')->fetchAll();
            $rq = (int)$pdo->query('SELECT COUNT(*) FROM reconquista WHERE ativo = 1')->fetchColumn();
            $rqAde = (int)$pdo->query('SELECT COUNT(*) FROM reconquista r WHERE r.ativo = 1 AND EXISTS (SELECT 1 FROM dna_base b WHERE b.proposta = r.adesao)')->fetchColumn();
            $rqMat = (int)$pdo->query('SELECT COUNT(*) FROM reconquista r WHERE r.ativo = 1 AND NOT EXISTS (SELECT 1 FROM dna_base b WHERE b.proposta = r.adesao) AND EXISTS (SELECT 1 FROM dna_base b WHERE b.matricula = r.matricula)')->fetchColumn();
            // conferência das ADEs dos Contratos fechados e dos Refins de toda a empresa com a Base DNA
            $nomes = $pdo->query('SELECT id, nome FROM perfis')->fetchAll(PDO::FETCH_KEY_PAIR);
            $conf = [];
            foreach (['fechou' => "SELECT id, cpf, nome_cliente, ade, valor, valor_informado, data_contato, resultado, consultor_id FROM acionamentos WHERE resultado = 'fechou' AND ade IS NOT NULL AND ade <> ''",
                      'refin' => "SELECT id, cpf, nome_cliente, ade, data_contrato, consultor_id FROM refins WHERE ade IS NOT NULL AND ade <> ''"] as $tp => $sql) {
                $c = ['total' => 0, 'ok' => 0, 'nao_achou' => 0, 'outro_cpf' => 0, 'valor_dif' => 0, 'ajustados' => 0, 'sem_conferir' => 0, 'problemas' => []];
                foreach (dna_conferir_ades($pdo->query($sql)->fetchAll(), $tp) as $x) {
                    $c['total']++; $d = $x['dna'] ?? null; $prob = null;
                    if (isset($x['valor_informado']) && $x['valor_informado'] !== null) $c['ajustados']++;
                    if (!$d) { $c['sem_conferir']++; continue; }
                    if (!$d['achou']) { $c['nao_achou']++; $prob = 'ADE não encontrada no DNA'; }
                    else if (!$d['cpf_ok']) { $c['outro_cpf']++; $prob = 'ADE de outro CPF no DNA'; }
                    else if ($tp === 'fechou' && $d['valor'] !== null && $x['valor'] !== null && abs($d['valor'] - (float)$x['valor']) >= 1) { $c['valor_dif']++; $prob = 'Valor diferente do DNA'; }
                    else $c['ok']++;
                    if ($prob && count($c['problemas']) < 200) $c['problemas'][] = ['ade' => $x['ade'], 'cpf' => $x['cpf'], 'cliente' => $x['nome_cliente'], 'data' => $tp === 'refin' ? $x['data_contrato'] : $x['data_contato'],
                        'fera' => $nomes[$x['consultor_id']] ?? null, 'valor' => isset($x['valor']) && $x['valor'] !== null ? (float)$x['valor'] : null, 'valor_dna' => $d['achou'] ? $d['valor'] : null, 'status_dna' => $d['achou'] ? ($d['status'] ?: $d['situacao']) : null, 'problema' => $prob];
                }
                $conf[$tp] = $c;
            }
            enviar(['conferencia' => $conf, 'propostas' => (int)$r['n'], 'cpfs' => (int)$r['cpfs'], 'de' => $r['de'], 'ate' => $r['ate'], 'envios' => $env,
                'anos' => array_map(function ($a) { return [$a['ano'], (int)$a['n']]; }, $anos), 'reconquista' => ['total' => $rq, 'ade' => $rqAde, 'matricula' => $rqMat]]);

        case 'baseDnaBuscar':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $q = trim((string)($req['q'] ?? ''));
            if (mb_strlen($q) < 3) enviar([]);
            $dig = preg_replace('/\D/', '', $q);
            if ($dig !== '' && strlen($dig) >= 5 && $dig === preg_replace('/[\s.\-\/]/', '', $q)) {
                $s = db()->prepare('SELECT * FROM dna_base WHERE proposta = ? OR cpf = ? OR matricula = ? ORDER BY data_implantacao DESC LIMIT 50');
                $s->execute([$dig, str_pad($dig, 11, '0', STR_PAD_LEFT), $dig]);
            } else {
                $s = db()->prepare('SELECT * FROM dna_base WHERE cliente LIKE ? ORDER BY data_implantacao DESC LIMIT 50');
                $s->execute(['%' . mb_strtoupper($q) . '%']);
            }
            enviar($s->fetchAll());

        case 'salvarReconquistaContato':
            $escopo = rq_escopo($me);
            $d = is_array($req['dados'] ?? null) ? $req['dados'] : [];
            $ad = (string)($d['adesao'] ?? '');
            $s = db()->prepare('SELECT franquia, consultor, responsavel_id, loja_split, loja_fixa, livre FROM reconquista WHERE adesao = ?'); $s->execute([$ad]);
            $fr = $s->fetch();
            if (!$fr || !rq_no_escopo($escopo, $fr, rq_ctx($perfis))) falha('Adesão não encontrada na base da Reconquista.', 404);
            $data = (string)($d['data_contato'] ?? '');
            if (!data_valida($data) || $data > date('Y-m-d')) falha('Informe a data do contato (hoje ou antes).');
            $canal = (string)($d['canal'] ?? '');
            if (!in_array($canal, ['whatsapp', 'ligacao', 'presencial'], true)) falha('Informe se o contato foi por WhatsApp, Ligação ou Presencial.');   // na Reconquista não tem Help Liga!
            $res = (string)($d['resultado'] ?? '');
            if (!in_array($res, ['promessa', 'interessado', 'retornar', 'sem_interesse', 'recusou', 'nao_atendeu', 'outro'], true)) falha('Escolha o resultado do contato.');
            $prox = (string)($d['proximo_contato'] ?? '');
            if ($prox !== '' && (!data_valida($prox) || $prox < $data)) falha('O próximo contato tem que ser na data do contato ou depois.');
            // telefone: obrigatório quando a adesão ainda não tem nenhum telefone (nem de contato anterior, nem da carteira/Agenda pelo CPF)
            $tel = texto($d['telefone'] ?? null, 30);
            if ($tel !== null) { $dg = preg_replace('/\D/', '', $tel); if (strlen($dg) < 10 || strlen($dg) > 11) falha('Informe o telefone do cliente com DDD.'); }
            else if (!rq_tem_telefone($ad)) falha('Esta adesão ainda não tem telefone: informe um telefone para contato.');
            // "Gerou promessa": obrigatório informar o número de protocolo (guardado na coluna ade)
            $ade = null;
            if ($res === 'promessa') { $ade = preg_replace('/\D/', '', (string)($d['ade'] ?? '')); if (strlen($ade) < 6 || strlen($ade) > 15) falha('Informe o número de protocolo (só números).'); }
            db()->prepare('INSERT INTO reconquista_contatos (adesao, autor_id, data_contato, canal, resultado, proximo_contato, observacao, telefone, ade, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$ad, $uid, $data, $canal, $res, $prox === '' ? null : $prox, texto($d['observacao'] ?? null, 2000), $tel, $ade, agora()]);
            // telefone novo da Reconquista vai para o cadastro único do cliente (pelo CPF da Base DNA)
            if ($tel !== null && ($cli = rq_cliente_adesao($ad))) cliente_atualizar($cli['cpf'], $cli['nome'], $tel, $uid);
            // fera que pega um cliente ainda sem dono (base compartilhada franquia-mãe + Joy): a adesão passa a ser dele
            $pegou = false;
            if (isset($escopo['fera']) && $fr['responsavel_id'] === null) {
                $u = db()->prepare('UPDATE reconquista SET responsavel_id = ?, atribuido_em = ? WHERE adesao = ? AND responsavel_id IS NULL');
                $u->execute([$uid, agora(), $ad]); $pegou = $u->rowCount() > 0;
            }
            enviar(['ok' => true, 'pegou' => $pegou]);

        case 'rqManualVerificar':
            // antes de inserir manualmente: o CPF é de alguma adesão da base? (de qual loja e com quem está) e já tem inserção manual?
            rq_escopo($me);
            $cpf = preg_replace('/\D/', '', (string)($req['cpf'] ?? ''));
            if (!cpf_valido($cpf)) enviar(['adesoes' => [], 'manuais' => []]);
            $ctx = rq_ctx($perfis); $nomeLoja = array_column($ctx['lojas'], 'nome', 'id'); $nomeP = array_column($perfis, 'nome', 'id');
            $ads = array_map(function ($a) use ($ctx, $nomeLoja, $nomeP) {
                return ['adesao' => $a['adesao'], 'status' => $a['status'], 'franquia' => $a['franquia'], 'lojas' => array_values(array_filter(array_map(function ($id) use ($nomeLoja) { return $nomeLoja[$id] ?? null; }, rq_lojas_adesao($a, $ctx)))),
                    'responsavel_id' => $a['responsavel_id'] === null ? null : (string)$a['responsavel_id'], 'responsavel' => $a['responsavel_id'] === null ? null : ($nomeP[$a['responsavel_id']] ?? null)];
            }, rq_adesoes_do_cpf($cpf));
            $s = db()->prepare('SELECT data_contato, protocolo, autor_id FROM reconquista_manuais WHERE cpf = ? ORDER BY id DESC LIMIT 5'); $s->execute([$cpf]);
            $man = array_map(function ($m) use ($nomeP) { return ['data' => $m['data_contato'], 'protocolo' => $m['protocolo'], 'autor' => $nomeP[$m['autor_id']] ?? null]; }, $s->fetchAll());
            enviar(['adesoes' => $ads, 'manuais' => $man]);

        case 'salvarReconquistaManual':
            // reconquista feita fora da base: Nome, CPF, Telefone, data (hoje por padrão) e protocolo.
            // Se o CPF é de uma adesão da base (de outra loja ou de outro fera), a adesão passa para quem inseriu:
            // fica registrado um contato "Gerou promessa" com o protocolo e a adesão sai da lista de quem estava com ela.
            $escopo = rq_escopo($me);
            $d = is_array($req['dados'] ?? null) ? $req['dados'] : [];
            $cpf = preg_replace('/\D/', '', (string)($d['cpf'] ?? ''));
            if (!cpf_valido($cpf)) falha('CPF inválido. Confira os dígitos.');
            $nome = texto($d['nome_cliente'] ?? null, 150);
            if (!$nome) falha('Informe o nome do cliente.');
            $tel = texto($d['telefone'] ?? null, 30); $dg = preg_replace('/\D/', '', (string)$tel);
            if (strlen($dg) < 10 || strlen($dg) > 11) falha('Informe o telefone do cliente com DDD.');
            $data = (string)($d['data_contato'] ?? '');
            if (!data_valida($data) || $data > date('Y-m-d')) falha('Informe a data (hoje ou antes).');
            $prot = preg_replace('/\D/', '', (string)($d['protocolo'] ?? ''));
            if (strlen($prot) < 6 || strlen($prot) > 15) falha('Informe o número de protocolo (só números).');
            $pdo = db();
            $s = $pdo->prepare('SELECT 1 FROM reconquista_manuais WHERE protocolo = ? UNION SELECT 1 FROM reconquista_contatos WHERE ade = ?'); $s->execute([$prot, $prot]);
            if ($s->fetchColumn()) falha('Este protocolo já foi registrado na Reconquista.');
            $obs = texto($d['observacao'] ?? null, 2000);
            // só o Master pode associar a reconquista a uma loja (senão fica na loja de quem inseriu)
            $lojaAssoc = null;
            if (isset($d['loja_id']) && $d['loja_id'] !== null && $d['loja_id'] !== '') {
                if ($me['nivel'] !== 'master') falha('Só o Master associa a reconquista a uma loja.', 403);
                $s = $pdo->prepare('SELECT id FROM lojas WHERE id = ?'); $s->execute([(int)$d['loja_id']]);
                $lojaAssoc = $s->fetchColumn(); if (!$lojaAssoc) falha('Loja não encontrada.'); $lojaAssoc = (int)$lojaAssoc;
            }
            $ads = rq_adesoes_do_cpf($cpf); $ad = $ads[0] ?? null;
            $t = agora();
            $pdo->beginTransaction();
            if ($ad) {
                $pdo->prepare('INSERT INTO reconquista_contatos (adesao, autor_id, data_contato, canal, resultado, proximo_contato, observacao, telefone, ade, criado_em) VALUES (?, ?, ?, NULL, ?, NULL, ?, ?, ?, ?)')
                    ->execute([$ad['adesao'], $uid, $data, 'promessa', trim('Inserção manual. ' . ($obs ?? '')), $tel, $prot, $t]);
                $pdo->prepare('UPDATE reconquista SET responsavel_id = ?, atribuido_em = ? WHERE adesao = ?')->execute([$uid, $t, $ad['adesao']]);
            }
            $pdo->prepare('INSERT INTO reconquista_manuais (cpf, nome_cliente, telefone, data_contato, protocolo, observacao, autor_id, loja_id, adesao, de_responsavel_id, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$cpf, $nome, $tel, $data, $prot, $obs, $uid, $lojaAssoc ?? loja_de($uid, $perfis), $ad['adesao'] ?? null, $ad && $ad['responsavel_id'] !== null && (int)$ad['responsavel_id'] !== $uid ? (int)$ad['responsavel_id'] : null, $t]);
            cliente_atualizar($cpf, $nome, $tel, $uid);
            $pdo->commit();
            enviar(['ok' => true, 'adesao' => $ad['adesao'] ?? null]);

        case 'salvarRqPromessas':
            // lista de adesões em Promessa no DNA que contam mesmo sem contato: superintendente e Master
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master mudam essa lista.', 403);
            preg_match_all('/\d{5,15}/', (string)($req['adesoes'] ?? ''), $mm);
            $l = array_values(array_unique($mm[0]));
            if (count($l) > 5000) falha('Adesões demais.');
            $pdo = db();
            $pdo->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['rq_promessas']);
            $pdo->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['rq_promessas', json_encode($l)]);
            enviar(['ok' => true, 'total' => count($l)]);

        case 'salvarRqMetas':
            // metas da Reconquista passadas pelo banco (por franquia): superintendente e Master
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master mudam as metas da Reconquista.', 403);
            $mes = (string)($req['mes'] ?? '');
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) falha('Informe o mês da meta.');
            $ms = [];
            foreach ((is_array($req['metas'] ?? null) ? $req['metas'] : []) as $cod => $v) {
                $cod = preg_replace('/\D/', '', (string)$cod); if ($cod === '' || strlen($cod) > 8) continue;
                if ($v === null || $v === '') continue;
                if (!is_numeric($v) || (int)$v < 0 || (int)$v > 100000) falha("Meta inválida para a franquia $cod.");
                if ((int)$v > 0) $ms[$cod] = (int)$v;
            }
            if (count($ms) > 300) falha('Metas demais.');
            $pdo = db(); $j = json_encode(['mes' => $mes, 'metas' => $ms]);
            $pdo->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['rq_metas']);
            $pdo->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['rq_metas', $j]);
            enviar(['ok' => true]);

        case 'associarReconquistaManualLoja':
            // só Master: escolhe a loja para a qual uma reconquista inserida manualmente conta
            if ($me['nivel'] !== 'master') falha('Só o Master associa a reconquista a uma loja.', 403);
            $pdo = db();
            $s = $pdo->prepare('SELECT id FROM reconquista_manuais WHERE id = ?'); $s->execute([(int)($req['id'] ?? 0)]);
            if (!$s->fetchColumn()) falha('Registro não encontrado.', 404);
            $lj = null;
            if (isset($req['loja_id']) && $req['loja_id'] !== null && $req['loja_id'] !== '') {
                $s = $pdo->prepare('SELECT id FROM lojas WHERE id = ?'); $s->execute([(int)$req['loja_id']]);
                $lj = $s->fetchColumn(); if (!$lj) falha('Loja não encontrada.'); $lj = (int)$lj;
            }
            $pdo->prepare('UPDATE reconquista_manuais SET loja_id = ? WHERE id = ?')->execute([$lj, (int)$req['id']]);
            enviar(['ok' => true]);

        case 'excluirReconquistaManual':
            rq_escopo($me);
            $s = db()->prepare('SELECT * FROM reconquista_manuais WHERE id = ?'); $s->execute([(int)($req['id'] ?? 0)]);
            $m = $s->fetch();
            if (!$m) falha('Registro não encontrado.', 404);
            if ((int)$m['autor_id'] !== $uid && $me['nivel'] !== 'master') falha('Só quem inseriu (ou o Master) pode apagar.', 403);
            $pdo = db(); $pdo->beginTransaction();
            if ($m['adesao']) {   // desfaz a ligação: apaga o contato do protocolo e devolve a adesão para quem estava com ela
                $pdo->prepare('DELETE FROM reconquista_contatos WHERE adesao = ? AND ade = ? AND autor_id = ?')->execute([$m['adesao'], $m['protocolo'], $m['autor_id']]);
                $pdo->prepare('UPDATE reconquista SET responsavel_id = ? WHERE adesao = ? AND responsavel_id = ?')->execute([$m['de_responsavel_id'], $m['adesao'], $m['autor_id']]);
            }
            $pdo->prepare('DELETE FROM reconquista_manuais WHERE id = ?')->execute([(int)$m['id']]);
            $pdo->commit();
            enviar(['ok' => true]);

        case 'excluirReconquistaContato':
            rq_escopo($me);
            $s = db()->prepare('SELECT autor_id FROM reconquista_contatos WHERE id = ?'); $s->execute([(int)($req['id'] ?? 0)]);
            $a = $s->fetch();
            if (!$a) falha('Contato não encontrado.', 404);
            if ((int)$a['autor_id'] !== $uid && $me['nivel'] !== 'master') falha('Só quem registrou (ou o Master) pode apagar este contato.', 403);
            db()->prepare('DELETE FROM reconquista_contatos WHERE id = ?')->execute([(int)$req['id']]);
            enviar(['ok' => true]);

        case 'salvarNmOcultas':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master editam o Número mágico.', 403);
            $row = db()->query('SELECT * FROM parcial_nm ORDER BY id DESC LIMIT 1')->fetch();
            if (!$row) falha('Envie primeiro o planejamento do mês.');
            $d = json_decode($row['dados'], true);
            $d['ocultas'] = is_array($req['ocultas'] ?? null) ? $req['ocultas'] : [];
            parcial_gravar('parcial_nm', parcial_nm_valida($d), $row['arquivo'], $uid);
            enviar(['ok' => true]);

        case 'salvarNmManual':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master editam o Número mágico.', 403);
            $row = db()->query('SELECT * FROM parcial_nm ORDER BY id DESC LIMIT 1')->fetch();
            if (!$row) falha('Envie primeiro o planejamento do mês.');
            $d = json_decode($row['dados'], true);
            $k = corta_txt(trim((string)($req['chave'] ?? '')), 0, 200);
            if ($k === '') falha('Fera inválida.');
            $vn = function ($v) { if ($v === null || $v === '') return null; if (!is_numeric($v) || (float)$v < 0 || (float)$v > 100000000) falha('Valor inválido.'); return round((float)$v, 2); };
            $nm = $vn($req['nm'] ?? null); $cnc = $vn($req['cnc'] ?? null);
            $man = is_array($d['manuais'] ?? null) ? $d['manuais'] : [];
            if ($nm === null && $cnc === null) unset($man[$k]); else $man[$k] = [$nm, $cnc];
            $d['manuais'] = $man;
            parcial_gravar('parcial_nm', parcial_nm_valida($d), $row['arquivo'], $uid);
            enviar(['ok' => true]);

        case 'salvarNmManualLoja':
            // visão Lojas: os 5 números de uma loja digitados à mão (ex.: São Francisco, que sai de São Fidelis)
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Somente o superintendente e o Master editam o Número mágico.', 403);
            $row = db()->query('SELECT * FROM parcial_nm ORDER BY id DESC LIMIT 1')->fetch();
            if (!$row) falha('Envie primeiro o planejamento do mês.');
            $d = json_decode($row['dados'], true);
            $k = corta_txt(trim((string)($req['chave'] ?? '')), 0, 100);
            if ($k === '') falha('Loja inválida.');
            $vs = [];
            foreach (array_slice(array_values(is_array($req['valores'] ?? null) ? $req['valores'] : []), 0, 5) as $v) {
                if ($v === null || $v === '') { $vs[] = null; continue; }
                if (!is_numeric($v) || (float)$v < 0 || (float)$v > 100000000) falha('Valor inválido.');
                $vs[] = round((float)$v, 2);
            }
            $vs = array_pad($vs, 5, null);
            $ml = is_array($d['manuais_loja'] ?? null) ? $d['manuais_loja'] : [];
            if (count(array_filter($vs, function ($x) { return $x !== null; })) === 0) unset($ml[$k]); else $ml[$k] = $vs;
            $d['manuais_loja'] = $ml;
            parcial_gravar('parcial_nm', parcial_nm_valida($d), $row['arquivo'], $uid);
            enviar(['ok' => true]);

        case 'numeroMagico':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $row = db()->query('SELECT * FROM parcial_nm ORDER BY id DESC LIMIT 1')->fetch();
            if (!$row) enviar(null);
            enviar(json_decode($row['dados'], true) + ['atualizado_em' => str_replace(' ', 'T', (string)$row['criado_em']), 'arquivo' => $row['arquivo']]);

        case 'digitadasDia':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $row = db()->query('SELECT * FROM parcial_digitadas ORDER BY id DESC LIMIT 1')->fetch();
            if (!$row) { $nc = nc_linhas_digitadas(date('Y-m-d')); enviar($nc ? ['dia' => date('Y-m-d'), 'linhas' => $nc, 'novo_consig' => count($nc), 'atualizado_em' => str_replace(' ', 'T', agora()), 'arquivo' => NC_ORIGEM] : null); }
            $d = json_decode($row['dados'], true);
            // Super Contas do Novo Consig do dia (03/11/2026)
            if (!empty($d['dia'])) { $nc = nc_linhas_digitadas($d['dia']); $tem = []; foreach ($d['linhas'] as $l) $tem[(string)$l[3]] = 1; foreach ($nc as $l) if (!isset($tem[$l[3]])) $d['linhas'][] = $l; if ($nc) $d['novo_consig'] = count($nc); }
            enviar(esteira_aplicar($d) + ['atualizado_em' => str_replace(' ', 'T', (string)$row['criado_em']), 'arquivo' => $row['arquivo']]);

        case 'esteira':
            // acompanhamento de propostas: em andamento (não pagas) e pagas nos últimos dias, com o dia do pagamento do Joy 360 e o do DNA
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $pdo = db(); $hoje = date('Y-m-d');
            $f = function ($r) use ($hoje) { $l = json_decode($r['linha'], true) ?: [];
                return ['proposta' => $r['proposta'], 'digitada_em' => $r['digitada_em'], 'agr' => $r['agr'], 'situacao' => $l[8] ?? '', 'loja' => $l[4] ?? '', 'loja_nome' => $l[5] ?? '', 'usuario' => $l[6] ?? '',
                    'produto' => $l[9] ?? '', 'valor_dig' => (float)($l[10] ?? 0), 'valor_pago' => $r['valor_pago'] === null ? null : (float)$r['valor_pago'], 'paga_em' => $r['paga_em'], 'origem' => $r['paga_origem'],
                    'data_status_dna' => $l[2] ?? '', 'dias' => (int)round((strtotime($hoje) - strtotime($r['digitada_em'])) / 86400), 'visto_nao_pago' => $r['ultima_nao_paga'] ? str_replace(' ', 'T', (string)$r['ultima_nao_paga']) : null];
            };
            $s = $pdo->prepare('SELECT * FROM dna_esteira WHERE paga_em IS NULL AND digitada_em >= ? ORDER BY digitada_em, proposta LIMIT 3000'); $s->execute([date('Y-m-d', strtotime('-30 days'))]);
            $and = array_map($f, $s->fetchAll());
            $s = $pdo->prepare('SELECT * FROM dna_esteira WHERE paga_em >= ? ORDER BY paga_em DESC, proposta LIMIT 3000'); $s->execute([date('Y-m-d', strtotime('-15 days'))]);
            $pag = array_map($f, $s->fetchAll());
            $ult = $pdo->query('SELECT MAX(atualizada_em) FROM dna_esteira')->fetchColumn();
            enviar(['andamento' => $and, 'pagas' => $pag, 'atualizado_em' => $ult ? str_replace(' ', 'T', (string)$ult) : null, 'total' => (int)$pdo->query('SELECT COUNT(*) FROM dna_esteira')->fetchColumn()]);

        case 'esteiraAjustar':
            // corrige à mão o dia do pagamento (ou tira o pagamento) de uma proposta
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('Só o superintendente e o Master corrigem o acompanhamento.', 403);
            $prop = texto($req['proposta'] ?? null, 30); $dia = (string)($req['paga_em'] ?? '');
            if (!$prop) falha('Informe a proposta.');
            if ($dia !== '' && (!data_valida($dia) || $dia > date('Y-m-d'))) falha('Dia do pagamento inválido.');
            $s = db()->prepare('UPDATE dna_esteira SET paga_em = ?, paga_origem = ?, ajustada_por = ?, atualizada_em = ?' . ($dia === '' ? ', ultima_nao_paga = ?' : '') . ' WHERE proposta = ?');
            $s->execute(array_merge([$dia === '' ? null : $dia, $dia === '' ? null : 'manual', $uid, agora()], $dia === '' ? [agora()] : [], [$prop]));
            if (!$s->rowCount()) falha('Proposta não encontrada no acompanhamento.', 404);
            enviar(['ok' => true]);

        case 'acumuladoCnc':
            if (nivel_n($me['nivel']) < nivel_n('superintendente')) falha('A aba Dados é só para superintendente e Master.', 403);
            $row = db()->query('SELECT * FROM parcial_acumulado ORDER BY id DESC LIMIT 1')->fetch();
            $mesA = extr_mes_atual('acumulado');
            if (!$row) { $d = nc_mesclar_acum(null, $mesA); enviar($d ? $d + ['atualizado_em' => str_replace(' ', 'T', agora()), 'arquivo' => NC_ORIGEM] : null); }
            $d = json_decode($row['dados'], true);
            enviar(nc_mesclar_acum($d, $d['mes'] ?? $mesA) + ['atualizado_em' => str_replace(' ', 'T', (string)$row['criado_em']), 'arquivo' => $row['arquivo']]);

        case 'parcialBaldes':
            // Baldes: coordenador de consignado, superintendente e Master veem tudo; o regional vê as lojas da regional dele;
            // supervisor e feras veem só a loja deles (pelo código da franquia). As lojas Joy veem os Baldes da franquia-mãe
            // (Joy São Gonçalo = Niterói, Joy Barra do Piraí = Valença, Joy Campo Grande = Campo Grande Norte, Joy São Francisco = São Fidelis).
            $row = db()->query('SELECT * FROM parcial_baldes ORDER BY id DESC LIMIT 1')->fetch();
            if (!$row) enviar(null);
            $d = json_decode($row['dados'], true);
            $todas = ve_todas_regionais($me);
            $base = ['atualizado_em' => str_replace(' ', 'T', (string)$row['criado_em']), 'arquivo' => $row['arquivo'], 'todas' => $todas, 'regional' => null, 'loja' => null];
            if ($todas) enviar($base + ['abas' => $d['abas']]);
            $ctx = rq_ctx($perfis);
            if ($me['nivel'] === 'regional') {
                $ids = array_map('intval', array_column(array_filter($ctx['lojas'], function ($l) use ($me) { return (int)$l['regional_id'] === (int)$me['id']; }), 'id'));
                $base['regional'] = $me['codigo'] ?: $me['nome'];
            } else {
                $lj = loja_de((int)$me['id'], $perfis);
                $ids = $lj ? [$lj] : [];
                foreach ($ctx['lojas'] as $l) if ((int)$l['id'] === $lj) $base['loja'] = $l['nome'];
            }
            $codigos = [];
            foreach ($ctx['lojas'] as $l) {
                if (!in_array((int)$l['id'], $ids, true)) continue;
                $c = codigo_franquia((string)$l['codigo']); if ($c) $codigos[$c] = true;
            }
            foreach ($ctx['porCod'] as $c => $lids) if (array_intersect($lids, $ids)) $codigos[(string)$c] = true;   // ex.: Campo Grande Norte pelo nome
            foreach ($ctx['sats'] as $sat) if ($sat['loja_id'] && in_array((int)$sat['loja_id'], $ids, true)) $codigos[$sat['mae']] = true;   // loja Joy: a franquia-mãe
            $abas = array_map(function ($a) use ($codigos) {
                $ls = array_values(array_filter($a['linhas'], function ($l) use ($codigos) { $c = codigo_franquia($l[0]); return $c !== null && isset($codigos[$c]); }));
                if (!$ls) $ls = [array_merge([null], array_fill(0, count($a['cols']) - 1, 0))];   // mantém as colunas mesmo sem lojas
                return ['nome' => $a['nome'], 'cols' => $a['cols'], 'linhas' => $ls];
            }, $d['abas']);
            enviar($base + ['abas' => $abas, 'lojas_regional' => count($codigos)]);

        case 'parcialMix':
        case 'parcialDesafio':
        case 'parcialCnc':
            // superintendente e Master veem tudo; os demais só a regional deles (filtrado aqui no servidor)
            $tipo = ['parcialMix' => 'mix', 'parcialDesafio' => 'desafio', 'parcialCnc' => 'cnc'][$acao];
            $row = db()->query("SELECT * FROM parcial_$tipo ORDER BY id DESC LIMIT 1")->fetch();
            if (!$row) enviar(null);
            $d = json_decode($row['dados'], true);
            $todas = ve_todas_regionais($me);
            $base = ['atualizado_em' => str_replace(' ', 'T', (string)$row['criado_em']), 'arquivo' => $todas ? $row['arquivo'] : null,
                'proj_empresa' => $tipo === 'mix' ? $d['total'][9] : ($tipo === 'desafio' ? $d['total'][4] : null), 'cab_coord' => $d['cab_coord'], 'cab_lojas' => $d['cab_lojas']];
            if ($tipo === 'mix') { $base['du'] = $d['du']; $base['dp'] = $d['dp']; }
            if ($tipo === 'cnc') $base['total'] = $d['total'];   // as cores comparam com o total da empresa
            if ($tipo === 'desafio' && isset($d['chaves']) && nivel_n($me['nivel']) >= nivel_n('superintendente')) $base['chaves'] = $d['chaves'];
            if ($todas) enviar($base + ['todas' => true, 'regional' => null, 'coord' => $d['coord'], 'lojas' => $d['lojas'], 'total' => $d['total']]);
            $cod = minha_regional_codigo($me, $perfis);
            $da = function ($l) use ($cod) { return $cod !== null && strtoupper(trim((string)$l[0])) === $cod; };
            enviar($base + ['todas' => false, 'regional' => $cod, 'coord' => array_values(array_filter($d['coord'], $da)), 'lojas' => array_values(array_filter($d['lojas'], $da))]);

        case 'carteira':
            if (!$master) falha('Somente o Master baixa a carteira.', 403);
            enviar(db()->query('SELECT cpf, nome_cliente, telefone1, telefone2, telefone3, atualizado_em FROM carteira ORDER BY nome_cliente, cpf')->fetchAll(PDO::FETCH_ASSOC));

        case 'carteiraResumo':
            if (!$master) falha('Somente o Master vê a carteira.', 403);
            enviar(['total' => (int)db()->query('SELECT COUNT(*) FROM carteira')->fetchColumn()]);

        case 'salvarOportunidade':
            // oportunidade perdida: só o registro do cliente, com a data de hoje (não é um contato e não entra nas fases)
            $d = is_array($req['dados'] ?? null) ? $req['dados'] : [];
            $tipo = (string)($d['tipo'] ?? '');
            if (!in_array($tipo, TIPOS_OPORTUNIDADE, true)) falha('Escolha o tipo: Inativo, Super conta ou Refin.');
            $cpf = preg_replace('/\D/', '', (string)($d['cpf'] ?? ''));
            if (!cpf_valido($cpf)) falha('CPF inválido. Confira os dígitos.');
            $tel = texto($d['telefone'] ?? null, 30);
            $dig = preg_replace('/\D/', '', (string)$tel);
            if (strlen($dig) < 10 || strlen($dig) > 11) falha('Informe o telefone do cliente com DDD.');
            $valor = valor_monetario($d['valor'] ?? null);
            if (!$valor || $valor <= 0) falha('Informe o valor do contrato.');
            $motivo = (string)($d['motivo'] ?? '');
            if (!in_array($motivo, MOTIVOS_RECUSA, true)) falha('Escolha o motivo da recusa: RD ou Bancos que não trabalhamos.');
            $consultor = (int)($d['consultor_id'] ?? $uid);
            $pdo = db();
            // cliente que está em uma fase: sai da fase e da agenda (o próximo contato recomeça na Fase 1)
            $acion = null; $faseSaida = null;
            if (!empty($d['acionamento_id'])) {
                $acion = buscar_acionamento((int)$d['acionamento_id']);
                if (!$acion || $acion['cpf'] !== $cpf || !$na_equipe($acion['consultor_id'])) falha('Cliente não encontrado na sua equipe.', 404);
                $s = $pdo->prepare('SELECT * FROM (' . SQL_FASE . ' WHERE a.cpf = ?) t ORDER BY t.data_contato DESC, t.id DESC LIMIT 1');
                $s->execute([$cpf]);
                $ult = $s->fetch();
                if (!$ult || (int)$ult['id'] !== (int)$acion['id']) falha('Este cliente teve um contato mais recente. Atualize a página e tente de novo.');
                if ($ult['resultado'] === 'fechou' || $ult['perdido'] !== null || (int)$ult['fase'] < 1) falha('Este cliente não está em uma fase.');
                $faseSaida = (int)$ult['fase'];
                $consultor = (int)$acion['consultor_id'];
            }
            if (!$na_equipe($consultor)) falha('Você só pode registrar para você ou para a sua equipe.', 403);
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO oportunidades (tipo, cpf, nome_cliente, telefone, valor, motivo, fase, observacao, consultor_id, data_insercao, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$tipo, $cpf, texto($d['nome_cliente'] ?? null, 150), $tel, $valor, $motivo, $faseSaida, texto($d['observacao'] ?? null, 2000), $consultor, date('Y-m-d'), $uid, agora()]);
            $id = (int)$pdo->lastInsertId();
            cliente_atualizar($cpf, texto($d['nome_cliente'] ?? null, 150), $tel, $uid);
            if ($acion) {
                $pdo->prepare('UPDATE acionamentos SET perdido = ?, atualizado_em = ?, atualizado_por = ? WHERE id = ?')->execute([$id, agora(), $uid, $acion['id']]);
                registrar_historico($acion['id'], 'alterou', $acion, buscar_acionamento($acion['id']), $uid);
            }
            $pdo->commit();
            $s = $pdo->prepare('SELECT * FROM oportunidades WHERE id = ?');
            $s->execute([$id]);
            enviar(oportunidade_publica($s->fetch()));

        case 'valorOportunidade':
            // só para registros antigos, feitos antes de o valor ser obrigatório: informa uma vez e não muda mais
            $s = db()->prepare('SELECT * FROM oportunidades WHERE id = ?');
            $s->execute([(int)($req['id'] ?? 0)]);
            $o = $s->fetch();
            if (!$o || !$na_equipe($o['consultor_id'])) falha('Oportunidade não encontrada.', 404);
            if ($o['valor'] !== null) falha('Esta oportunidade já tem valor do contrato, e ele não pode ser alterado.');
            $valor = valor_monetario($req['valor'] ?? null);
            if (!$valor || $valor <= 0) falha('Informe o valor do contrato.');
            $u = db()->prepare('UPDATE oportunidades SET valor = ? WHERE id = ? AND valor IS NULL');
            $u->execute([$valor, (int)$o['id']]);
            if (!$u->rowCount()) falha('Esta oportunidade já tem valor do contrato, e ele não pode ser alterado.');
            $s->execute([(int)$o['id']]);
            enviar(oportunidade_publica($s->fetch()));

        /* ---------------- Seguros (inserção manual: nome, CPF e ADE; visão pela hierarquia, como as outras abas) ---------------- */
        case 'seguros':
            if (!seguros_pode($me)) falha('A aba Seguros ainda não foi liberada.', 403);
            $f = is_array($req['filtros'] ?? null) ? $req['filtros'] : [];
            $ph = implode(',', array_fill(0, count($equipe), '?'));
            $w = ["consultor_id IN ($ph)"]; $p = $equipe;
            if (!empty($f['de'])) { if (!data_valida($f['de'])) falha('Data inválida.'); $w[] = 'data_insercao >= ?'; $p[] = $f['de']; }
            if (!empty($f['ate'])) { if (!data_valida($f['ate'])) falha('Data inválida.'); $w[] = 'data_insercao <= ?'; $p[] = $f['ate']; }
            // os pendentes aparecem sempre (qualquer data), para ninguém deixar de validar
            if (!empty($f['de']) || !empty($f['ate'])) { $w = ['(' . implode(' AND ', $w) . " OR (consultor_id IN ($ph) AND status = 'pendente'))"]; $p = array_merge($p, $equipe); }
            $s = db()->prepare('SELECT * FROM seguros WHERE ' . implode(' AND ', $w) . ' ORDER BY data_insercao DESC, id DESC');
            $s->execute($p);
            enviar(array_map('seguro_publico', $s->fetchAll()));

        case 'salvarSeguro':
            falha('A inserção e a validação de seguros foram desativadas. Os números de seguros vêm do Painel FAM + MED.', 410);
            if (!seguros_pode($me)) falha('A aba Seguros ainda não foi liberada.', 403);
            $d = is_array($req['dados'] ?? null) ? $req['dados'] : [];
            $nome = texto($d['nome_cliente'] ?? null, 150);
            if (!$nome) falha('Informe o nome do cliente.');
            $cpf = preg_replace('/\D/', '', (string)($d['cpf'] ?? ''));
            if (!cpf_valido($cpf)) falha('CPF inválido. Confira os dígitos.');
            $ade = preg_replace('/\D/', '', (string)($d['ade'] ?? ''));
            if (strlen($ade) < 6 || strlen($ade) > 15) falha('Informe a ADE (só números).');
            $produto = (string)($d['produto'] ?? '');
            if (!in_array($produto, ['med', 'fam'], true)) falha('Escolha o produto: Bmg MED ou Vida Familiar.');
            $consultor = (int)($d['consultor_id'] ?? $uid);
            if (!$na_equipe($consultor)) falha('Você só pode registrar para você ou para a sua equipe.', 403);
            // data do seguro: hoje ou antes (para lançar os seguros que já foram feitos)
            $data = (string)($d['data'] ?? date('Y-m-d'));
            if (!data_valida($data) || $data > date('Y-m-d') || $data < '2020-01-01') falha('Informe a data do seguro (hoje ou antes).');
            $pdo = db();
            $s = $pdo->prepare('SELECT consultor_id, data_insercao FROM seguros WHERE ade = ?'); $s->execute([$ade]);
            if ($x = $s->fetch()) falha('Esta ADE já foi inserida em ' . date('d/m/Y', strtotime($x['data_insercao'])) . ($na_equipe($x['consultor_id']) ? '' : ' por outra equipe') . '.');
            // inserido pelo superintendente/Master: já entra validado; pelos demais, fica pendente de validação
            $val = seguros_valida($me);
            $pdo->prepare('INSERT INTO seguros (cpf, nome_cliente, ade, produto, consultor_id, data_insercao, criado_por, criado_em, status, validado_por, validado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$cpf, $nome, $ade, $produto, $consultor, $data, $uid, agora(), $val ? 'validado' : 'pendente', $val ? $uid : null, $val ? agora() : null]);
            $id = (int)$pdo->lastInsertId();
            cliente_atualizar($cpf, $nome, null, $uid);
            $s = $pdo->prepare('SELECT * FROM seguros WHERE id = ?'); $s->execute([$id]);
            enviar(seguro_publico($s->fetch()));

        case 'salvarSegurosPlanilha':
            // painel FAM + MED: lido no navegador da planilha Racional de metas (aba Geral produtos); só superintendente e Master
            if (!seguros_pode($me)) falha('A aba Seguros ainda não foi liberada.', 403);
            if (!seguros_valida($me)) falha('Somente o superintendente e o Master enviam a planilha de seguros.', 403);
            $d = is_array($req['dados'] ?? null) ? $req['dados'] : null;
            if (!$d) falha('Planilha inválida.');
            $n = function ($v) { return is_numeric($v) ? round((float)$v, 6) : null; };
            $t = function ($v, $max = 80) { return corta_txt(trim((string)$v), 0, $max); };
            $lin = function ($l) use ($n, $t) { if (!is_array($l) || count($l) !== 10) falha('Linha inválida na planilha de seguros.'); $l = array_values($l); return array_merge([$t($l[0], 20), $t($l[1])], array_map($n, array_slice($l, 2))); };
            $bru = function ($l) use ($n, $t) { if (!is_array($l) || count($l) !== 4) falha('Linha inválida nos dados brutos.'); $l = array_values($l); return [$t($l[0], 150), $t($l[1], 60), $n($l[2]), $n($l[3])]; };
            $lista = function ($k, $f, $max) use ($d) { $x = is_array($d[$k] ?? null) ? array_values($d[$k]) : []; if (count($x) > $max) falha('Planilha grande demais.'); return array_map($f, $x); };
            $out = ['du' => max(0, min(31, (int)($d['du'] ?? 0))), 'dp' => max(0, min(31, (int)($d['dp'] ?? 0))),
                'coord' => $lista('coord', $lin, 30), 'lojas' => $lista('lojas', $lin, 200), 'total' => isset($d['total']) ? $lin($d['total']) : null,
                'bruto_lojas' => $lista('bruto_lojas', $bru, 600), 'bruto_feras' => $lista('bruto_feras', $bru, 2000)];
            if (!$out['lojas']) falha('Nenhum time na planilha de seguros.');
            // histórico mês a mês: fica a última planilha de cada mês (a nova substitui só a do mesmo mês)
            $pdo = db(); $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO parcial_seguros (dados, arquivo, criado_em, criado_por) VALUES (?, ?, ?, ?)')->execute([json_encode($out, JSON_UNESCAPED_UNICODE), texto($req['arquivo'] ?? null, 150), agora(), $uid]);
            $novo = (int)$pdo->lastInsertId();
            $pdo->prepare('DELETE FROM parcial_seguros WHERE id <> ? AND criado_em >= ? AND criado_em < ?')->execute([$novo, date('Y-m-01'), date('Y-m-01', strtotime('first day of next month'))]);
            $pdo->commit();
            enviar(['ok' => true]);

        case 'segurosMetas':
            // metas de seguros do mês (por time), dias úteis e feriados: superintendente e Master
            if (!seguros_valida($me)) falha('Somente o superintendente e o Master cadastram as metas de seguros.', 403);
            $mes = preg_match('/^\d{4}-\d{2}$/', (string)($req['mes'] ?? '')) ? (string)$req['mes'] : date('Y-m');
            $cfg = sgp_cfg($mes, $perfis);
            $regs = []; foreach ($perfis as $p) if ($p['nivel'] === 'regional' && $p['codigo'] && !empty($p['ativo'])) $regs[] = strtoupper(trim($p['codigo']));
            foreach ($cfg['times'] as $t) if ($t['regional']) $regs[] = $t['regional'];
            $regs = array_values(array_unique($regs)); sort($regs);
            $semTime = [];
            $s = db()->prepare('SELECT dados FROM parcial_seguros WHERE criado_em >= ? AND criado_em < ? ORDER BY id DESC LIMIT 1'); $s->execute([$mes . '-01', date('Y-m-01', strtotime($mes . '-01 +1 month'))]);
            if ($row = $s->fetch()) { $d = json_decode($row['dados'], true); $semTime = $d['sem_time'] ?? []; }
            $joys = []; foreach (rq_ctx($perfis)['sats'] as $sat) if ($sat['loja_id']) $joys[] = ['loja_id' => (int)$sat['loja_id'], 'nome' => $sat['nome'], 'mae' => (string)$sat['mae']];
            enviar(['mes' => $mes, 'cfg' => $cfg, 'du_auto' => sgp_dias_uteis($mes, $cfg['feriados'] ?? []), 'regionais' => $regs, 'sem_time' => $semTime, 'times_padrao' => SGP_TIMES, 'joys' => $joys]);

        case 'salvarSegurosMetas':
            if (!seguros_valida($me)) falha('Somente o superintendente e o Master cadastram as metas de seguros.', 403);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $mes)) falha('Mês inválido.');
            $c = is_array($req['cfg'] ?? null) ? $req['cfg'] : [];
            $times = [];
            foreach (array_slice(is_array($c['times'] ?? null) ? $c['times'] : [], 0, 80) as $t) {
                $nome = texto($t['nome'] ?? null, 60); if (!$nome) continue;
                $times[] = ['nome' => $nome, 'regional' => strtoupper(texto($t['regional'] ?? null, 20) ?? ''), 'cod' => preg_match('/^\d{3,}$/', (string)($t['cod'] ?? '')) ? (string)$t['cod'] : null,
                    'joy' => !empty($t['joy']) ? (int)$t['joy'] : null, 'meta' => max(0, round((float)($t['meta'] ?? 0), 2))];
            }
            if (!$times) falha('Cadastre pelo menos um time.');
            $fer = []; foreach (is_array($c['feriados'] ?? null) ? $c['feriados'] : [] as $f) if (data_valida((string)$f) && substr((string)$f, 0, 7) === $mes) $fer[] = (string)$f;
            $coord = []; foreach (is_array($c['coord'] ?? null) ? $c['coord'] : [] as $k => $v) { $k = strtoupper(texto($k, 20) ?? ''); if ($k !== '') $coord[$k] = texto($v, 60) ?? ''; }
            $du = isset($c['du']) && $c['du'] !== '' && $c['du'] !== null ? max(1, min(31, (int)$c['du'])) : null;
            $todas = sgp_metas_todas(); $todas[$mes] = ['feriados' => array_values(array_unique($fer)), 'du' => $du, 'times' => $times, 'coord' => $coord];
            $pdo = db(); $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM sistema WHERE chave = ?')->execute(['sgp_metas']);
            $pdo->prepare('INSERT INTO sistema (chave, valor) VALUES (?, ?)')->execute(['sgp_metas', json_encode($todas, JSON_UNESCAPED_UNICODE)]);
            // o painel do mês que veio do BI é refeito na hora com as metas novas
            $s = $pdo->prepare('SELECT id, dados FROM parcial_seguros WHERE criado_em >= ? AND criado_em < ? ORDER BY id DESC LIMIT 1'); $s->execute([$mes . '-01', date('Y-m-01', strtotime($mes . '-01 +1 month'))]);
            $refeito = false;
            if (($row = $s->fetch()) && ($d = json_decode($row['dados'], true)) && ($d['fonte'] ?? '') === 'bi' && !empty($d['bi'])) {
                $pdo->prepare('UPDATE parcial_seguros SET dados = ? WHERE id = ?')->execute([json_encode(sgp_montar($d['bi'], $mes, $perfis), JSON_UNESCAPED_UNICODE), (int)$row['id']]); $refeito = true;
            }
            $pdo->commit();
            enviar(['ok' => true, 'painel_refeito' => $refeito]);

        case 'enviarSegurosBi':
            // exportação do Extrator Produção Seguros (BI) enviada pela tela
            if (!seguros_valida($me)) falha('Somente o superintendente e o Master enviam os seguros.', 403);
            $f = $_FILES['arquivo'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) falha('A planilha não chegou ao servidor.');
            if ((int)$f['size'] > 10 * 1024 * 1024) falha('Planilha grande demais.');
            $nome = basename((string)($f['name'] ?? 'seguros.xlsx'));
            $g = preg_match('/\.csv$/i', $nome) ? csv_linhas($f['tmp_name']) : xlsx_linhas($f['tmp_name']);
            $lsBi = sgp_bi_linhas($g);
            if ($lsBi && count($lsBi[0]) > 5) enviar(sgp_gravar_mes_dias($lsBi, 'BI · ' . $nome, $uid, $perfis));   // com Data Digitação: o mês dia a dia
            $diaF = sgp_bi_dia($g);   // exportação filtrada por um dia: vai para a Produção do dia (não mexe no painel do mês)
            if (($req['tipo'] ?? '') === 'dia') { $dia = (string)($req['dia'] ?? '') ?: $diaF; if (!$dia || !data_valida($dia) || $dia > date('Y-m-d')) falha('Escolha o dia da produção (a exportação não diz o dia).'); enviar(sgp_gravar_dia(sgp_bi_linhas($g), $dia, 'BI · ' . $nome, $uid, $perfis)); }
            if ($diaF) enviar(sgp_gravar_dia(sgp_bi_linhas($g), $diaF, 'BI · ' . $nome, $uid, $perfis));
            enviar(sgp_gravar_bi(sgp_bi_linhas($g), 'BI · ' . $nome, $uid, $perfis));

        case 'enviarSegurosFechamento':
            // fechamento do mês: exportação do BI com Qtd Contrato e Qtd Seguro (ver sgp_fechamento_linhas)
            if (!seguros_valida($me)) falha('Somente o superintendente e o Master enviam os seguros.', 403);
            $f = $_FILES['arquivo'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) falha('A planilha não chegou ao servidor.');
            if ((int)$f['size'] > 10 * 1024 * 1024) falha('Planilha grande demais.');
            $nome = basename((string)($f['name'] ?? 'fechamento.xlsx'));
            $g = preg_match('/\.csv$/i', $nome) ? csv_linhas($f['tmp_name']) : xlsx_linhas($f['tmp_name']);
            $mes = (string)($req['mes'] ?? ''); if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) || $mes > date('Y-m')) falha('Escolha o mês do fechamento.');
            $mesArq = sgp_fechamento_mes($g);
            if ($mesArq && $mesArq !== $mes) falha('A exportação é de ' . substr($mesArq, 5, 2) . '/' . substr($mesArq, 0, 4) . ' (filtro Mês/Ano - Produção), e o mês escolhido é ' . substr($mes, 5, 2) . '/' . substr($mes, 0, 4) . '.');
            enviar(sgp_gravar_fechamento(sgp_fechamento_linhas($g), $mes, 'Fechamento · ' . $nome, $uid, $perfis));

        case 'segurosDia':
            // Produção do dia dos seguros: mesma visão do painel (todas as regionais para quem vê tudo; a regional para os demais)
            if (!seguros_pode($me)) falha('A aba Seguros ainda não foi liberada.', 403);
            $dias = db()->query('SELECT dia FROM sgp_dia ORDER BY dia DESC LIMIT 60')->fetchAll(PDO::FETCH_COLUMN);
            $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($req['dia'] ?? '')) ? (string)$req['dia'] : ($dias[0] ?? null);
            if (!$dia) enviar(null);
            $s = db()->prepare('SELECT * FROM sgp_dia WHERE dia = ?'); $s->execute([$dia]); $row = $s->fetch();
            if (!$row) enviar(['vazio' => true, 'dia' => $dia, 'dias' => $dias]);
            $d = sgd_meta_minima(json_decode($row['dados'], true) ?: []);
            $todas = ve_todas_regionais($me); $sup = seguros_valida($me);
            $base = ['dia' => $dia, 'dias' => $dias, 'atualizado_em' => str_replace(' ', 'T', (string)$row['criado_em']), 'arquivo' => $todas ? $row['arquivo'] : null, 'tem_diaria' => !empty($d['tem_diaria'])]
                + ($sup ? ['sem_time' => $d['sem_time'] ?? [], 'feras' => $d['feras'] ?? []] : []);
            if ($todas) enviar($base + ['todas' => true, 'regional' => null, 'coord' => $d['coord'], 'lojas' => $d['lojas'], 'total' => $d['total']]);
            $cod = minha_regional_codigo($me, $perfis);
            $da = function ($l) use ($cod) { return $cod !== null && strtoupper(trim((string)$l[0])) === $cod; };
            $soLojas = nivel_n($me['nivel']) < nivel_n('regional');
            enviar($base + ['todas' => false, 'regional' => $cod, 'coord' => $soLojas ? [] : array_values(array_filter($d['coord'], $da)), 'lojas' => array_values(array_filter($d['lojas'], $da))]);

        case 'segurosPlanilha':
            // superintendente, coordenador e Master veem tudo; o regional, a regional dele (coordenação e times); as lojas, só o quadro dos times da regional
            if (!seguros_pode($me)) falha('A aba Seguros ainda não foi liberada.', 403);
            // meses com painel guardado (o mais recente primeiro) e o mês pedido (sem mês: o atual / o último)
            $meses = array_values(array_unique(array_map(function ($c) { return substr((string)$c, 0, 7); }, db()->query('SELECT criado_em FROM parcial_seguros ORDER BY criado_em DESC')->fetchAll(PDO::FETCH_COLUMN))));
            $mes = preg_match('/^\d{4}-\d{2}$/', (string)($req['mes'] ?? '')) ? (string)$req['mes'] : ($meses[0] ?? date('Y-m'));
            $s = db()->prepare('SELECT * FROM parcial_seguros WHERE criado_em >= ? AND criado_em < ? ORDER BY id DESC LIMIT 1');
            $s->execute([$mes . '-01', date('Y-m-01', strtotime($mes . '-01 +1 month'))]);
            $row = $s->fetch();
            if (!$row) enviar($meses ? ['vazio' => true, 'mes' => $mes, 'meses' => $meses] : null);
            $d = sgp_somar_aprovados(json_decode($row['dados'], true), '9999-12-31', $perfis, date('Y-m-t', strtotime($mes . '-01')));   // 27/10/2026: inserção de seguros no app desativada, o painel fica só com a planilha
            $todas = ve_todas_regionais($me);   // superintendente, Master, coordenador de consignado e coordenadora da qualidade
            $base = ['atualizado_em' => str_replace(' ', 'T', (string)$row['criado_em']), 'arquivo' => $todas ? $row['arquivo'] : null, 'du' => $d['du'], 'dp' => $d['dp'],
                'proj_empresa' => $d['total'][8] ?? null, 'app' => $d['app'], 'mes' => $mes, 'meses' => $meses, 'fonte' => $d['fonte'] ?? 'planilha', 'fechado_em' => $d['fechado_em'] ?? null] + (seguros_valida($me) ? ['sem_time' => $d['sem_time'] ?? []] : []);
            // dados brutos: só superintendente e Master
            $bruto = nivel_n($me['nivel']) >= nivel_n('superintendente') ? ['bruto_lojas' => $d['bruto_lojas'], 'bruto_feras' => $d['bruto_feras']] : [];
            if ($todas) enviar($base + ['todas' => true, 'regional' => null, 'coord' => $d['coord'], 'lojas' => $d['lojas'], 'total' => $d['total']] + $bruto);
            $cod = minha_regional_codigo($me, $perfis);
            $da = function ($l) use ($cod) { return $cod !== null && strtoupper(trim((string)$l[0])) === $cod; };
            // lojas (fera, estagiário e supervisor): só o quadro dos times; o quadro das coordenadoras é do regional para cima
            $soLojas = nivel_n($me['nivel']) < nivel_n('regional');
            enviar($base + ['todas' => false, 'regional' => $cod, 'coord' => $soLojas ? [] : array_values(array_filter($d['coord'], $da)), 'lojas' => array_values(array_filter($d['lojas'], $da))]);

        case 'validarSeguros':
            falha('A inserção e a validação de seguros foram desativadas. Os números de seguros vêm do Painel FAM + MED.', 410);
            // painel de validação: superintendente e Master validam ou recusam (com motivo); "reabrir" volta para pendente
            if (!seguros_pode($me)) falha('A aba Seguros ainda não foi liberada.', 403);
            if (!seguros_valida($me)) falha('Só o superintendente e o Master validam seguros.', 403);
            $acao = (string)($req['operacao'] ?? '');
            if (!in_array($acao, ['validar', 'recusar', 'reabrir'], true)) falha('Ação inválida.');
            $motivo = texto($req['motivo'] ?? null, 500);
            if ($acao === 'recusar' && !$motivo) falha('Informe o motivo da recusa.');
            $ids = array_slice(array_values(array_unique(array_map('intval', is_array($req['ids'] ?? null) ? $req['ids'] : []))), 0, 2000);
            if (!$ids) falha('Nenhum seguro escolhido.');
            $pdo = db(); $n = 0; $s = $pdo->prepare('SELECT consultor_id FROM seguros WHERE id = ?');
            $u = $pdo->prepare('UPDATE seguros SET status = ?, validado_por = ?, validado_em = ?, motivo = ? WHERE id = ?');
            $pdo->beginTransaction();
            foreach ($ids as $id) {
                $s->execute([$id]); $c = $s->fetchColumn(); if ($c === false || !$na_equipe($c)) continue;
                $u->execute($acao === 'reabrir' ? ['pendente', null, null, null, $id] : [$acao === 'validar' ? 'validado' : 'recusado', $uid, agora(), $acao === 'recusar' ? $motivo : null, $id]); $n++;
            }
            $pdo->commit();
            if (!$n) falha('Nenhum seguro foi alterado.');
            enviar(['alterados' => $n]);

        case 'excluirSeguro':
            if (!seguros_pode($me)) falha('A aba Seguros ainda não foi liberada.', 403);
            $s = db()->prepare('SELECT * FROM seguros WHERE id = ?'); $s->execute([(int)($req['id'] ?? 0)]);
            $x = $s->fetch();
            if (!$x || !$na_equipe($x['consultor_id'])) falha('Seguro não encontrado.', 404);
            // quem inseriu, ou um superior (supervisor para cima) da pessoa; depois de validado, só o superintendente/Master
            if ((int)$x['criado_por'] !== $uid && nivel_n($me['nivel']) < 1) falha('Só quem inseriu ou um superior pode apagar.', 403);
            if (($x['status'] ?? 'pendente') === 'validado' && !seguros_valida($me)) falha('Este seguro já foi validado: só o superintendente ou o Master pode apagar.', 403);
            db()->prepare('DELETE FROM seguros WHERE id = ?')->execute([(int)$x['id']]);
            enviar(['ok' => true]);

        case 'oportunidades':
            $f = is_array($req['filtros'] ?? null) ? $req['filtros'] : [];
            $ph = implode(',', array_fill(0, count($equipe), '?'));
            $w = ["consultor_id IN ($ph)"]; $p = $equipe;
            if (!empty($f['cpf'])) { $w[] = 'cpf = ?'; $p[] = preg_replace('/\D/', '', (string)$f['cpf']); }
            if (!empty($f['de'])) { if (!data_valida($f['de'])) falha('Data inválida.'); $w[] = 'data_insercao >= ?'; $p[] = $f['de']; }
            if (!empty($f['ate'])) { if (!data_valida($f['ate'])) falha('Data inválida.'); $w[] = 'data_insercao <= ?'; $p[] = $f['ate']; }
            $s = db()->prepare('SELECT * FROM oportunidades WHERE ' . implode(' AND ', $w) . ' ORDER BY data_insercao DESC, id DESC');
            $s->execute($p);
            enviar(array_map('oportunidade_publica', $s->fetchAll()));

        case 'refins':
            // A aba de refins é só para Supervisor e níveis acima
            if (nivel_n($me['nivel']) < 1) falha('A aba de refins é só para supervisores e níveis acima.', 403);
            $f = is_array($req['filtros'] ?? null) ? $req['filtros'] : [];
            $ph = implode(',', array_fill(0, count($equipe), '?'));
            $where = ["consultor_id IN ($ph)"];
            $params = $equipe;
            $mapa = ['contratoDe' => 'data_contrato >= ?', 'contratoAte' => 'data_contrato <= ?', 'refinDe' => 'data_refin >= ?', 'refinAte' => 'data_refin <= ?'];
            foreach ($mapa as $k => $cond) {
                if (!empty($f[$k])) { if (!data_valida($f[$k])) falha('Data inválida no filtro.'); $where[] = $cond; $params[] = $f[$k]; }
            }
            if (!empty($f['cpf'])) { $where[] = 'cpf = ?'; $params[] = preg_replace('/\D/', '', (string)$f['cpf']); }
            $s = db()->prepare('SELECT * FROM refins WHERE ' . implode(' AND ', $where) . ' ORDER BY data_contrato DESC, id DESC');
            $s->execute($params);
            enviar(dna_conferir_ades(array_map('refin_publico', $s->fetchAll()), 'refin'));

        case 'salvarRefin':
            // Qualquer pessoa pode marcar o refin de um cliente seu logo depois do "Fechou".
            // Editar refins e marcar para outra pessoa: só Supervisor e acima.
            $d = is_array($req['dados'] ?? null) ? $req['dados'] : [];
            $id = isset($req['id']) && $req['id'] ? (int)$req['id'] : null;
            $chefe = nivel_n($me['nivel']) >= 1;
            if ($id && !$chefe) falha('Só supervisores e níveis acima alteram refins.', 403);
            $cpf = preg_replace('/\D/', '', (string)($d['cpf'] ?? ''));
            if (!cpf_valido($cpf)) falha('CPF inválido. Confira os dígitos.');
            $tipo = 'cnc';   // o foco da Agenda é CNC: todo refin é registrado como CNC
            $contrato = (string)($d['data_contrato'] ?? '');
            if (!data_valida($contrato) || $contrato > date('Y-m-d')) falha('A data do contrato não pode ser no futuro.');
            $data_refin = (string)($d['data_refin'] ?? '');
            if (!data_valida($data_refin)) falha('Informe a data a partir da qual o refin pode ser feito.');
            if ($data_refin < $contrato) falha('A data do refin precisa ser depois da data do contrato.');
            $primeira = isset($d['primeira_parcela']) && $d['primeira_parcela'] !== '' ? (string)$d['primeira_parcela'] : null;
            if ($primeira !== null && (!data_valida($primeira) || $primeira < $contrato)) falha('A primeira parcela precisa ser depois da data do contrato.');
            $parcelas = isset($d['parcelas']) && $d['parcelas'] !== '' && $d['parcelas'] !== null ? (int)$d['parcelas'] : null;
            if ($parcelas !== null && ($parcelas < 1 || $parcelas > 420)) falha('O número de parcelas precisa estar entre 1 e 420.');
            $consultor = (int)($d['consultor_id'] ?? $uid);
            if (!$na_equipe($consultor)) falha('Você só pode marcar refins para você ou para a sua equipe.', 403);
            if (!$chefe && $consultor !== $uid) falha('Você só pode marcar refins dos seus clientes.', 403);
            $acion_id = isset($d['acionamento_id']) && $d['acionamento_id'] ? (int)$d['acionamento_id'] : null;
            if ($acion_id) { $a = buscar_acionamento($acion_id); if (!$a || !$na_equipe($a['consultor_id']) || $a['cpf'] !== $cpf) $acion_id = null; }
            $valores = [$cpf, texto($d['nome_cliente'] ?? null, 150), texto($d['telefone'] ?? null, 30), texto($d['ade'] ?? null, 40), $tipo,
                $contrato, $data_refin, $primeira, $parcelas, texto($d['observacao'] ?? null, 2000), $consultor];
            $pdo = db();
            $pdo->beginTransaction();
            if ($id) {
                $antes = buscar_refin($id);
                if (!$antes || !$na_equipe($antes['consultor_id'])) falha('Refin não encontrado.', 404);
                if ((int)$antes['consultor_id'] !== $consultor) falha('Para mudar o responsável pelo cliente, use "Transferir cliente". Assim a mudança fica registrada para todos.');
                $pdo->prepare('UPDATE refins SET cpf = ?, nome_cliente = ?, telefone = ?, ade = ?, tipo = ?, data_contrato = ?, data_refin = ?, primeira_parcela = ?, parcelas = ?, observacao = ?, consultor_id = ?, atualizado_por = ?, atualizado_em = ? WHERE id = ?')
                    ->execute(array_merge($valores, [$uid, agora(), $id]));
                registrar_historico_refin($id, 'alterou', $antes, buscar_refin($id), $uid);
            } else {
                $t = agora();
                $pdo->prepare('INSERT INTO refins (cpf, nome_cliente, telefone, ade, tipo, data_contrato, data_refin, primeira_parcela, parcelas, observacao, consultor_id, acionamento_id, criado_por, criado_em, atualizado_por, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute(array_merge($valores, [$acion_id, $uid, $t, $uid, $t]));
                $id = (int)$pdo->lastInsertId();
                registrar_historico_refin($id, 'criou', null, buscar_refin($id), $uid);
            }
            cliente_atualizar($cpf, $valores[1], $valores[2], $uid);
            $pdo->commit();
            enviar(refin_publico(buscar_refin($id)));

        case 'excluirRefin':
            if (!$master) falha('Somente o Master pode excluir refins.', 403);
            $id = (int)($req['id'] ?? 0);
            $antes = buscar_refin($id);
            if (!$antes) falha('Refin não encontrado.', 404);
            db()->beginTransaction();
            db()->prepare('DELETE FROM refins WHERE id = ?')->execute([$id]);
            registrar_historico_refin($id, 'excluiu', $antes, null, $uid);
            db()->commit();
            enviar(null);

        case 'historicoRefin':
            if (nivel_n($me['nivel']) < 1) falha('A aba de refins é só para supervisores e níveis acima.', 403);
            $id = (int)($req['id'] ?? 0);
            $r = buscar_refin($id);
            if (!$master && (!$r || !$na_equipe($r['consultor_id']))) enviar([]);
            $s = db()->prepare('SELECT * FROM historico_refin WHERE refin_id = ? ORDER BY em, id');
            $s->execute([$id]);
            enviar(array_map(function ($h) {
                return ['id' => (int)$h['id'], 'acao' => $h['acao'],
                    'dados_antigos' => $h['dados_antigos'] ? json_decode($h['dados_antigos'], true) : null,
                    'dados_novos' => $h['dados_novos'] ? json_decode($h['dados_novos'], true) : null,
                    'usuario_id' => $h['usuario_id'] === null ? null : (string)$h['usuario_id'],
                    'em' => str_replace(' ', 'T', (string)$h['em'])];
            }, $s->fetchAll()));

        case 'transferencias':
            if ($me['nivel'] === 'coordenador' || $me['nivel'] === 'qualidade') falha('Seu cargo não tem acesso às transferências.', 403);
            // Só veem uma transferência: quem perdeu o cliente, quem recebeu e as pessoas acima
            // deles na hierarquia (e o Master). Quem não tem mais acesso ao cliente vê o CPF mascarado.
            $f = is_array($req['filtros'] ?? null) ? $req['filtros'] : [];
            $ph = implode(',', array_fill(0, count($equipe), '?'));
            $where = ["(t.de_id IN ($ph) OR t.para_id IN ($ph))"];
            $params = array_merge($equipe, $equipe);
            if (!empty($f['de'])) { if (!data_valida($f['de'])) falha('Data inválida no filtro.'); $where[] = 't.em >= ?'; $params[] = $f['de'] . ' 00:00:00'; }
            if (!empty($f['ate'])) { if (!data_valida($f['ate'])) falha('Data inválida no filtro.'); $where[] = 't.em <= ?'; $params[] = $f['ate'] . ' 23:59:59'; }
            if (!empty($f['cpf'])) { $where[] = 't.cpf = ?'; $params[] = preg_replace('/\D/', '', (string)$f['cpf']); }
            $s = db()->prepare('SELECT t.*, pd.nome AS de_nome, pd.ativo AS de_ativo, pp.nome AS para_nome, pf.nome AS feito_nome
                FROM transferencias t
                LEFT JOIN perfis pd ON pd.id = t.de_id
                LEFT JOIN perfis pp ON pp.id = t.para_id
                LEFT JOIN perfis pf ON pf.id = t.feito_por
                WHERE ' . implode(' AND ', $where) . ' ORDER BY t.em DESC, t.id DESC LIMIT 3000');
            $s->execute($params);
            $vis = db()->prepare("SELECT (SELECT COUNT(*) FROM acionamentos WHERE cpf = ? AND consultor_id IN ($ph)) + (SELECT COUNT(*) FROM refins WHERE cpf = ? AND consultor_id IN ($ph))");
            $cache = [];
            enviar(array_map(function ($r) use ($vis, $equipe, &$cache) {
                if (!isset($cache[$r['cpf']])) { $vis->execute(array_merge([$r['cpf']], $equipe, [$r['cpf']], $equipe)); $cache[$r['cpf']] = (int)$vis->fetchColumn() > 0; }
                $acesso = $cache[$r['cpf']];
                $c = $r['cpf'];
                return [
                    'id' => (int)$r['id'],
                    'cpf' => $acesso ? $c : null,
                    'cpf_mascarado' => '***.' . substr($c, 3, 3) . '.' . substr($c, 6, 3) . '-**',
                    'nome_cliente' => $r['nome_cliente'],
                    'acesso' => $acesso,
                    'de_id' => (string)$r['de_id'], 'de_nome' => $r['de_nome'], 'de_ativo' => (bool)(int)$r['de_ativo'],
                    'para_id' => (string)$r['para_id'], 'para_nome' => $r['para_nome'],
                    'feito_por' => (string)$r['feito_por'], 'feito_nome' => $r['feito_nome'],
                    'motivo' => $r['motivo'], 'registros' => (int)$r['registros'],
                    'em' => str_replace(' ', 'T', (string)$r['em']),
                ];
            }, $s->fetchAll()));
    }
    falha('Ação desconhecida.');
} catch (ErroAgenda $e) {
    if (db_em_transacao()) db()->rollBack();
    http_response_code($e->status);
    echo json_encode(['ok' => false, 'erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if (db_em_transacao()) db()->rollBack();
    error_log('Agenda de Negócios: ' . $e->getMessage());
    http_response_code(500);
    $msg = $e instanceof PDOException && stripos($e->getMessage(), 'connect') !== false
        ? 'Não foi possível conectar ao banco de dados. Confira o arquivo config.php.'
        : 'Erro no servidor. Tente de novo; se continuar, avise o administrador.';
    // superintendente e Master veem o motivo técnico (para mandar ao suporte); os demais, só a mensagem geral
    if (isset($me) && is_array($me) && nivel_n($me['nivel'] ?? '') >= nivel_n('superintendente')) $msg .= ' Detalhe: ' . mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 300);
    echo json_encode(['ok' => false, 'erro' => $msg], JSON_UNESCAPED_UNICODE);
}

function db_em_transacao()
{
    try { return db()->inTransaction(); } catch (Throwable $e) { return false; }
}
