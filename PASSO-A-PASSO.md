# Agenda de Negócios NÚMERO MÁGICO: instalação na Hostinger

Site: **agendanumeromagico.com.br**

Siga na ordem e marque cada item. Tempo estimado: 30 a 40 minutos.
O `LEIA-ME.md` explica o uso do sistema depois de instalado.

---

## Antes de começar

- [ ] Acesso ao **hPanel** da Hostinger.
- [ ] O domínio **agendanumeromagico.com.br** registrado (na Hostinger ou apontado para ela).
- [ ] O arquivo `agenda-de-negocios.zip` (a versão mais recente) no seu computador.
- [ ] Um editor de texto simples (o Bloco de Notas serve; **não use o Word**).
- [ ] Um bloco de anotações para guardar nomes e senhas que você vai criar.

---

## Passo 1 · Criar o site

1. No hPanel, vá em **Sites** e clique em **Adicionar site** (ou **Criar ou migrar um site**).
2. Escolha a opção de **site vazio** (sem WordPress e sem construtor de sites).
3. Informe o domínio `agendanumeromagico.com.br` e conclua.
4. Ao terminar, abra o **Painel** desse site. Todos os passos abaixo são feitos dentro dele.

> Se o domínio acabou de ser registrado, ele pode levar algumas horas para começar a abrir. Enquanto isso, siga os próximos passos.

## Passo 2 · Criar o banco de dados

1. No painel do site, abra **Bancos de dados › Gerenciamento** (Bancos de dados MySQL).
2. Preencha:
   - **Nome do banco:** `agenda`
   - **Usuário:** `agenda`
   - **Senha:** crie uma senha forte (ou use o gerador).
3. Clique em **Criar**.
4. Na lista que aparece embaixo, **anote os nomes completos**. A Hostinger coloca um prefixo, por exemplo:
   - banco: `u123456789_agenda`
   - usuário: `u123456789_agenda`
5. **Anote também a senha.**

## Passo 3 · Preencher o config.php

1. No seu computador, descompacte o `agenda-de-negocios.zip`.
2. Abra o arquivo `config.php` no Bloco de Notas.
3. Preencha os três campos com o que você anotou no Passo 2:
   ```php
   'nome'     => 'u123456789_agenda',   // nome completo do banco
   'usuario'  => 'u123456789_agenda',   // usuário completo
   'senha'    => 'a-senha-do-banco',    // senha do usuário do banco
   ```
   Deixe `'servidor' => 'localhost'` como está. Mantenha as aspas simples e as vírgulas exatamente como estão. Não mude o resto do arquivo.
4. Salve o arquivo.

## Passo 4 · Enviar os arquivos

1. No painel do site, abra **Arquivos › Gerenciador de Arquivos**.
2. Entre na pasta **public_html**.
3. Se houver um arquivo `default.php` ou `index.php` da própria Hostinger, **apague**.
4. Clique no ícone de **Enviar (Upload)** e envie o `agenda-de-negocios.zip`.
5. Clique com o botão direito no zip e escolha **Extrair**. Quando pedir a pasta, deixe em branco ou use `.` para extrair **na própria public_html**.
6. **Substitua o `config.php`** da pasta pelo que você preencheu no Passo 3 (envie de novo e confirme a substituição). Outra opção: clique duas vezes no `config.php` dentro do Gerenciador de Arquivos e preencha ali mesmo.
7. Confira que a **public_html** tem exatamente isto:

   ```
   .htaccess
   config.php
   conexao.php
   index.html
   instalar.php
   servidor.php
   LEIA-ME.md
   PASSO-A-PASSO.md
   dados/            (com um .htaccess dentro)
   ```
8. Apague o arquivo `agenda-de-negocios.zip` da pasta.

> Os arquivos devem ficar **direto** na public_html, e não dentro de uma subpasta. Se aparecer uma pasta `agenda-de-negocios/`, você usou um zip antigo.

## Passo 5 · Conferir a versão do PHP

1. No painel do site, abra **Avançado › Configuração do PHP**.
2. Escolha **PHP 8.1 ou mais novo** (o mínimo é 7.4) e salve.
3. Na aba **Extensões do PHP**, confirme que **pdo_mysql** está marcada (na Hostinger ela já vem ligada).

## Passo 6 · Ativar o HTTPS

1. No painel do site, abra **Segurança › SSL**.
2. Confira se o certificado de `agendanumeromagico.com.br` está **Ativo**. Se não estiver, clique em **Instalar SSL** e escolha o gratuito. Pode levar alguns minutos.
3. Depois que o certificado estiver ativo, ligue a opção **Forçar HTTPS** (fica na mesma tela de SSL ou em **Domínios**).

> Não é preciso editar o `.htaccess` para isso: o "Forçar HTTPS" da Hostinger já faz o redirecionamento.

## Passo 7 · Instalar

1. No navegador, abra: `https://agendanumeromagico.com.br/instalar.php`
2. Se aparecer uma lista vermelha "Antes de instalar, resolva", veja a seção **Problemas comuns** abaixo.
3. Preencha **seu nome, seu e-mail e uma senha forte** e clique em **Instalar**.
   Esse é o seu usuário **Master**. Guarde a senha num lugar seguro.
4. Deve aparecer "Pronto! O sistema foi instalado."

## Passo 8 · Apagar o instalar.php (obrigatório)

1. No Gerenciador de Arquivos, apague o arquivo `instalar.php` da public_html.
2. Abra `https://agendanumeromagico.com.br/instalar.php` de novo: deve dar **erro 404 (não encontrado)**.

## Passo 9 · Testar a segurança

Abra cada endereço abaixo. **Nenhum** deve mostrar conteúdo:

| Endereço | Resultado esperado |
|---|---|
| `https://agendanumeromagico.com.br/config.php` | Erro 403 (proibido) |
| `https://agendanumeromagico.com.br/conexao.php` | Erro 403 (proibido) |
| `https://agendanumeromagico.com.br/dados/` | Erro 403 (proibido) |
| `http://agendanumeromagico.com.br` (sem o "s") | Redireciona para `https://` |

Se algum mostrar conteúdo, **pare** e me avise antes de cadastrar clientes.

## Passo 10 · Primeiro acesso e equipe

1. Abra `https://agendanumeromagico.com.br` e entre com o e-mail e a senha do Master.
2. Na aba **Usuários**, clique em **+ Novo usuário** e cadastre o **superintendente** e depois as **regionais**. Para cada regional, preencha o **Código da regional** (ex.: RJ1, RJ2, RJ3, SP).
3. Desça até **Lojas** e cadastre todas as lojas com **+ Nova loja**: nome, código e a **Regional** da loja (fixa).
4. Volte a **+ Novo usuário** e cadastre os **supervisores** (escolhendo a **loja**: o superior vira a regional da loja sozinho) e depois os **feras** (escolhendo o supervisor; a loja vem dele).
5. A cada cadastro, o sistema mostra o e-mail e a **senha provisória**. Envie para a pessoa por um canal seguro.
6. No primeiro acesso, cada pessoa cria a própria senha.

## Passo 11 · Teste final (5 minutos)

- [ ] Entre como um fera (janela anônima do navegador) e registre um contato de teste, escolhendo **WhatsApp** ou **Ligação**.
- [ ] Salve um contato com **Fechou** e confira se abre a janela do refin.
- [ ] Abra a aba **Contratos fechados**: o contrato deve aparecer com a data de hoje. Teste o **Voltar para as fases** e confira se o cliente voltou para a agenda.
- [ ] Entre como o supervisor dele e confira se o contato aparece.
- [ ] Entre como outro supervisor e confira se **não** aparece.
- [ ] Entre como o regional e abra a aba **Relatório**: o fera deve aparecer na loja certa.
- [ ] Entre como o superintendente e teste o **Baixar Excel (.xlsx)** do Relatório e dos Contratos fechados.
- [ ] Como Master, exclua os registros de teste.

## Passo 12 · Backup

1. No painel do site, abra **Arquivos › Backups** e confira com que frequência a Hostinger faz backup automático no seu plano (diário ou semanal).
2. Para um backup na hora, abra **Bancos de dados** › backups do banco e baixe o backup do `u123456789_agenda`.
3. Recomendo baixar uma cópia do banco toda semana e guardar fora da Hostinger.

---

## Problemas comuns

| O que aparece | O que fazer |
|---|---|
| "Não foi possível conectar ao banco MySQL" | Confira no `config.php` o nome completo do banco, o usuário completo (com o prefixo `u…_`) e a senha. O servidor deve ser `localhost`. |
| "A extensão pdo_mysql do PHP não está ativa" | Ative em **Avançado › Configuração do PHP › Extensões do PHP** (Passo 5). |
| "A versão do PHP é ..." | Troque para PHP 8.1 ou mais novo (Passo 5). |
| Aparece a página padrão da Hostinger em vez do sistema | Apague o `default.php` da public_html (Passo 4, item 3) e confira se o `index.html` está direto na public_html. |
| "Erro 500" em todas as páginas logo depois de enviar os arquivos | Edite o `.htaccess` e coloque um `#` no começo da linha `Options -Indexes`. |
| A página abre em branco ou com "Erro 500" | Confira se o `config.php` foi salvo sem apagar aspas ou vírgulas. Se continuar, troque a versão do PHP e tente de novo. |
| "O servidor respondeu de forma inesperada" | O PHP não está rodando ou falta o `servidor.php`. Confira a lista de arquivos do Passo 4. |
| O site não abre | Domínio novo pode levar algumas horas para propagar. Confira em **Domínios** se ele está apontado para a Hostinger. |
| Esqueci a senha do Master | Se houver outro Master, ele gera uma senha provisória. Se não houver, me chame que eu passo o comando para redefinir pelo phpMyAdmin. |

Se travar em qualquer passo, mande um print da tela que eu te ajudo a seguir.
