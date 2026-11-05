# Agenda de Negócios NÚMERO MÁGICO: instalação e uso

A Agenda de Negócios NÚMERO MÁGICO funciona sozinha, dentro do servidor da empresa. As telas, o login, as senhas e todos os dados ficam no seu servidor. O sistema não usa nenhum serviço externo, nenhuma chave de acesso de terceiros e nenhuma conexão com bancos ou financeiras. Ele também não baixa nada da internet, nem fontes.

## Arquivos

| Arquivo | Para que serve | Precisa editar? |
|---|---|---|
| `index.html` | As telas do sistema | Não |
| `servidor.php` | Confere o login e as permissões de cada nível e grava os dados | Não |
| `conexao.php` | Liga o sistema ao banco de dados e cria as tabelas | Não |
| `config.php` | Dados de acesso ao banco de dados | **Sim** |
| `instalar.php` | Instalação: cria as tabelas e o primeiro usuário Master. Apague depois de usar | Não |
| `.htaccess` e `dados/.htaccess` | Impedem que alguém abra os arquivos internos pelo navegador | Não |

## O que o servidor precisa ter

- **PHP 7.4 ou mais novo**
- **Um destes bancos de dados:**
  - **MySQL ou MariaDB**: o que as hospedagens com cPanel oferecem. É o recomendado.
  - **SQLite**: o banco fica num único arquivo. Não é preciso criar banco nenhum. Serve bem para servidor interno.

Qualquer hospedagem com cPanel que já roda o WordPress do site atende esses requisitos.

---

## Opção A: na hospedagem do site (cPanel)

1. **Crie o subdomínio.** Em cPanel › Domínios, crie, por exemplo, `agenda.joycred.com.br`. Anote a pasta dele, algo como `public_html/agenda`.
2. **Crie o banco de dados.** Em cPanel › Assistente de banco de dados MySQL:
   - crie um banco, por exemplo `agenda`;
   - crie um usuário com uma senha forte;
   - dê a esse usuário **todos os privilégios** no banco.

   Anote o nome do banco, o usuário e a senha. O cPanel costuma colocar um prefixo nos nomes, como `conta_agenda`.
3. **Preencha o `config.php`.** Abra o arquivo num editor de texto e coloque o nome do banco, o usuário e a senha na parte `'mysql'`.
4. **Envie os arquivos.** No Gerenciador de Arquivos, envie todos os arquivos para a pasta do subdomínio, incluindo a pasta `dados`.
   - Os arquivos `.htaccess` começam com ponto e podem ficar ocultos.
   - Ative "Mostrar arquivos ocultos" para conferir que eles foram enviados.
5. **Ative o HTTPS.** Em cPanel › SSL/TLS Status, ative o certificado do subdomínio. Normalmente é gratuito.
6. **Instale.** Abra `https://agenda.joycred.com.br/instalar.php` no navegador e crie o seu usuário Master.
7. **Apague o `instalar.php`** do servidor.

Pronto. O sistema fica em `https://agenda.joycred.com.br`.

## Opção B: num servidor interno da empresa

Use um computador ou servidor que fique ligado durante o expediente, com Windows ou Linux.

1. **Instale um servidor web com PHP.**
   - **Windows:** o caminho mais simples é o **XAMPP**, que já vem com Apache, PHP e MariaDB.
   - **Linux:** instale Apache e PHP pelo gerenciador de pacotes.
2. **Copie os arquivos** para a pasta pública do servidor web. No XAMPP, é a pasta `C:\xampp\htdocs\agenda`.
3. **Escolha o banco no `config.php`:**
   - **Mais simples:** troque `'banco' => 'mysql'` por `'banco' => 'sqlite'`. Não é preciso criar nada; o arquivo do banco é criado sozinho na pasta `dados`.
   - **Com MariaDB/MySQL:** crie um banco e um usuário (no XAMPP, pelo phpMyAdmin) e preencha a parte `'mysql'`.
4. **Instale.** No próprio servidor, abra `http://localhost/agenda/instalar.php` e crie o usuário Master. Depois apague o `instalar.php`.
5. **Libere o acesso para a equipe.** Os computadores da rede acessam pelo endereço do servidor, por exemplo `http://192.168.0.10/agenda`. Peça à equipe de TI para:
   - fixar o endereço IP do servidor;
   - liberar o acesso no firewall só para a rede interna.

---

## Cadastrar a equipe

Tudo é feito dentro do sistema, na aba **Usuários**. O Master gerencia todo mundo e as lojas. **Regionais e superintendentes** também veem essa aba, mas só para a própria equipe:
- o **regional** cadastra supervisores e feras, só nas lojas da regional dele, e desliga ou gera senha provisória para as pessoas da regional;
- o **superintendente** faz o mesmo com regionais, supervisores e feras abaixo dele;
- ninguém cadastra ou altera alguém do mesmo nível ou acima, nem pessoas de outra equipe; só o Master cadastra e altera lojas.

**Estagiário:** é um nível igual ao de fera no dia a dia (registra contatos, tem agenda, fica abaixo de um supervisor e vê só os próprios clientes). A diferença está no Relatório: os contatos do estagiário **somam no total da loja e entram na média**, mas ele **não conta como fera** no divisor da média "contatos por fera por dia" nem na média da empresa. Assim, os contatos dele ajudam a loja e ter um estagiário não aumenta a meta da loja. No Excel, ele aparece na aba Feras sem posição no ranking e sem cor.

No topo da lista de usuários há filtros: **Pessoa** (digite parte do nome ou do e-mail), **Nível**, **Superior**, **Loja** e **Situação** (Ativo, Senha provisória ou Bloqueado). O botão **Limpar filtros** volta a mostrar todos.


1. **Cadastre o superintendente e as regionais:** clique em **+ Novo usuário**. Para cada regional, preencha o **Código da regional** (ex.: RJ1).
2. **Cadastre as lojas:** no fim da aba Usuários, clique em **+ Nova loja** e informe o nome (ex.: "Rio de Janeiro · Centro (RJ)"), o código (ex.: "56842") e a **Regional** da loja. A regional é fixa da loja: o supervisor que for ligado a ela passa a responder a essa regional automaticamente, mesmo se o supervisor for trocado.
3. **Cadastre supervisores e feras:** clique em **+ Novo usuário** e informe nome, e-mail, nível e, para o supervisor, a **loja**. O superior do supervisor é preenchido sozinho com a regional da loja. O sistema gera uma **senha provisória**.
   Para mudar uma loja de regional, basta editar a loja e escolher a nova regional: o supervisor dela (e a equipe) passa para a nova regional na hora.
   Os feras herdam a loja do supervisor; só escolha uma loja para o fera se ele trabalhar numa loja diferente da do supervisor.
4. Passe o e-mail e a senha provisória para a pessoa. No primeiro acesso, o sistema pede que ela crie uma senha pessoal, que nem o Master fica sabendo.

**Se alguém esquecer a senha:** o Master abre a pessoa na aba Usuários e gera uma nova senha provisória.

**Se alguém sair da empresa:** o Master desmarca **Acesso liberado** e o login da pessoa para de funcionar na hora. Ninguém precisa da senha dela, porque quem está acima já vê tudo o que ela registrou. A pessoa continua aparecendo nos filtros e na aba Equipe como "(desligado)". Os clientes dela são redistribuídos pela aba Transferências (veja abaixo).

**Se quem sair for um supervisor:** ao desligar um supervisor que está ligado a uma loja, a carteira dele (clientes, fases, refins e histórico) e a equipe de feras ficam guardadas na loja. Na aba Usuários, a loja aparece como "Carteira guardada · aguardando supervisor". Quando o Master cadastrar ou ligar outro supervisor ativo a essa loja, ele recebe tudo automaticamente: os clientes passam para ele, com cada um registrado na aba Transferências, e os feras passam a ficar abaixo dele. Se a loja já tiver outro supervisor ativo quando o anterior for desligado, a carteira passa para ele na hora. Enquanto a loja estiver sem supervisor, o regional continua vendo tudo.

## O que cada nível pode fazer

| | Fera | Supervisor | Regional | Superintendente | Master |
|---|---|---|---|---|---|
| Registrar e editar os próprios contatos | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver contatos | só os seus | sua equipe | seus supervisores e equipes | todas as regionais | tudo |
| Aba Contratos fechados | os seus | os seus e da equipe | os seus e da equipe | os seus e da equipe | todos |
| Voltar um contrato fechado para as fases | ✓ | ✓ | ✓ | ✓ | ✓ |
| Aba Equipe (resultados por pessoa) | | ✓ | ✓ | ✓ | ✓ |
| Aba Relatório: só a própria equipe (supervisor) ou regional, com filtro por loja | | ✓ | ✓ | ✓ | ✓ |
| Aba Relatório: visão de todas as lojas | | | | ✓ | ✓ |
| Transferir clientes da própria equipe (para si ou para outra pessoa) | | ✓ | ✓ | ✓ | ✓ |
| Marcar refin logo depois de um "Fechou" | ✓ | ✓ | ✓ | ✓ | ✓ |
| Aba Refins (ver, marcar à mão e editar) | | ✓ | ✓ | ✓ | ✓ |
| Ver as transferências | as que o envolvem | as da sua equipe | as da sua equipe | as da sua equipe | todas |
| Excluir registros | | | | | ✓ |
| Copiar listas para o Excel (Contatos, Contratos fechados e Refins) | | | ✓ | ✓ | ✓ |
| Baixar o Relatório em Excel (.xlsx) | | | ✓ (só a regional dele) | ✓ | ✓ |
| Baixar os Contratos fechados em Excel (.xlsx) | | | | ✓ | ✓ |
| Baixar as Oportunidades perdidas em Excel (.xlsx) | | | ✓ | ✓ | ✓ |
| Aba Usuários: cadastrar, desligar e gerar senha provisória para a própria equipe (níveis abaixo do seu) | | | ✓ | ✓ | ✓ |
| Cadastrar e alterar lojas; gerenciar usuários de qualquer equipe | | | | | ✓ |

**Coordenador de consignado:** tem os mesmos direitos de um **Regional**, mas enxerga **todas as regionais** (agenda, contatos, contratos fechados, oportunidades, equipe, refins, relatório com a visão "Todas as lojas" e as parciais completas). Ele **não tem acesso às Transferências**: a aba não aparece e o servidor recusa ver ou fazer transferências. Na aba Usuários, cadastra, desliga e gera senha provisória para feras, estagiários e supervisores de qualquer regional (não mexe em regionais nem acima). Não baixa o Excel dos Contratos fechados nem atualiza as parciais (isso continua com superintendente e Master). Quem cadastra um coordenador: o superintendente ou o Master; o superior dele é o superintendente.

Essas regras são conferidas no servidor (`servidor.php`), e não só na tela. Mesmo alguém com conhecimento técnico não consegue ver ou alterar o que o nível dele não permite.

## CPF já cadastrado

- **A mesma pessoa não cadastra o mesmo CPF duas vezes.** Se alguém usar "+ Novo contato" com um CPF que já é dela, o sistema avisa "Você já cadastrou este cliente" e não salva. O novo contato com esse cliente é registrado pela ficha dele, ou pelo botão **Registrar contato** na agenda. Assim o histórico e as fases continuam num cliente só.
- **Exceções: contrato fechado ou cliente que não atendeu.** Se o último contato da pessoa com esse CPF foi "Fechou" ou "Não atendeu", o CPF pode ser cadastrado de novo, inclusive pela mesma pessoa.
- **Outra pessoa pode cadastrar um CPF que já existe.** Nesse caso, o nome e o telefone já cadastrados são preenchidos sozinhos, mesmo que ela não tenha acesso aos contatos de quem cadastrou antes. Só o nome e o telefone são reaproveitados; as observações e o histórico continuam visíveis apenas para quem tem acesso. O contato entra na fase seguinte do cliente.

## Telefone obrigatório e botão Ligar

- Todo contato novo (inclusive Inserção manual e contrato inserido) exige o **telefone do cliente com DDD**.
- Na Agenda de retornos e na ficha do cliente aparece o botão verde **Ligar**. Ele abre o discador do aparelho já com o número (no celular, o discador ou o aplicativo de telefonia escolhido como padrão; no computador, o programa de ligação que estiver configurado para links de telefone).
- Ao lado do Ligar fica o botão **WhatsApp**, que abre a conversa com o número do cliente numa nova aba (WhatsApp Web ou o aplicativo do computador; no celular, o próprio aplicativo). Não envia nenhuma mensagem sozinho: só abre a conversa.
- Cliente antigo sem telefone: na agenda aparece **Informar telefone**, e ao abrir a ficha o sistema pede o número. Ao salvar, o telefone é gravado em todos os contatos desse cliente da sua equipe (fica no histórico de alterações).

## Importar carteira (só Master)

Para salvar a carteira de clientes da empresa no sistema, o **Master** tem, na Agenda de retornos, o botão **Importar carteira** (ninguém mais vê esse botão, e o servidor recusa se outra pessoa tentar).

1. Clique em **Importar carteira** e depois em **Baixar modelo (.xlsx)**.
2. Copie os clientes para a aba **Carteira** do modelo, um por linha: **CPF** (obrigatório), Nome do cliente, Telefone 1, Telefone 2 e Telefone 3 (com DDD). Telefone vazio, sem DDD ou inválido é simplesmente ignorado: o cliente entra com CPF e nome. Apague a linha de exemplo.
3. Volte em **Importar carteira**, escolha o arquivo (.xlsx ou .csv), confira o resumo e clique em **Importar**.

A carteira **não é contato**: não tem fera, não entra em fase, agenda nem relatório. Se um CPF já estiver na carteira, os dados são atualizados com o que vier preenchido (nada é apagado), então dá para importar de novo sem duplicar. Quando alguém registrar um contato com um CPF da carteira, o nome e o telefone já vêm preenchidos. A janela mostra quantos clientes a carteira tem e o link **Baixar carteira (.xlsx)**, que baixa a carteira inteira no mesmo formato do modelo (dá para corrigir no Excel e importar de novo).

## Atualização automática

O site se atualiza sozinho, sem precisar apertar F5:

- **A cada 10 segundos** nas telas Agenda de retornos, Contatos, Contratos fechados, Oportunidades perdidas, Transferências, Relatório, Equipe e Refins.
- **A cada 60 segundos** nas parciais (Parcial MIX, Desafio do dia e Parcial CNC).
- **Usuários:** só quando a pessoa volta para a aba ou troca de tela.
- Também atualiza na hora ao trocar de tela e ao voltar para a aba do site.

Como funciona: o site pergunta ao servidor só "mudou alguma coisa na minha equipe?" (uma resposta de poucos bytes). Se não mudou nada, não faz mais nada; se mudou, recarrega só os dados da tela aberta. Cada pessoa olha só a própria equipe: o fera só recarrega quando algo muda nos clientes dele.

- Com a aba do navegador em segundo plano, a checagem para (economiza servidor).
- Com um formulário aberto, a tela não atualiza, para não apagar o que está sendo digitado; ao fechar o formulário, atualiza.
- Se o servidor demorar para responder, o site espaça as checagens automaticamente e volta ao normal quando ele melhora.

O `.htaccess` também avisa o navegador para sempre conferir se há versão nova do site: depois de subir uma atualização, ninguém precisa de Ctrl+F5.

## Menu lateral: Principal e Parcial

À esquerda fica o menu com duas opções (no celular, ele abre pelo botão ☰):

- **Principal:** as abas do dia a dia (Agenda de retornos, Contatos, Contratos fechados, Oportunidades perdidas, Equipe, Relatório, Refins, Transferências e Usuários, conforme o nível). O número ao lado mostra os retornos atrasados.
- **Parcial:** as parciais da empresa: **Parcial MIX**, **Desafio do dia**, **Parcial CNC** e **Baldes** (este só de regional para cima).

Ao trocar de seção e voltar, o sistema reabre a última aba usada naquela seção.

No computador, o botão **Minimizar** (no pé do menu) deixa só os ícones, para sobrar mais espaço na tela; clique de novo para expandir. Cada navegador lembra a escolha.

## Extração › Acumulado CNC

No menu lateral, abaixo de **Parcial**, fica a seção **Extração**. Só o **superintendente** e o **Master** a veem. Os outros níveis não têm o item no menu, e o servidor também recusa. Dentro dela está o **Acumulado CNC**, que substitui a planilha Extracao_acumulado.xlsx enquanto a produção acumulada do site não é corrigida.

- **Como enviar:** no portal do BMG, baixe o relatório de **propostas pagas** em .csv. Como o portal só deixa extrair alguns dias por vez, pode ser um arquivo do dia 01 ao 16 e outro do dia 17 em diante. Na aba, clique em **Enviar extração (.csv)** e escolha um ou mais arquivos de uma vez. **Não precisa trocar ponto por vírgula**: o sistema entende o "235.90" do CSV.
- **Como o mês vai se juntando:** os arquivos novos substituem só os dias que eles cobrem; os outros dias do mês continuam como estão. Exemplo: depois de enviar o arquivo do dia 01 ao 16, basta enviar todo dia o arquivo do dia 17 até hoje. Um arquivo de outro mês começa o acumulado do zero. Há também a opção **Começar do zero**.
- **O que mostra:** produção acumulada, propostas pagas, franquias com produção, os dias com pagamento (bom para ver se faltou algum dia), a tabela **por franquia** (na mesma ordem da planilha, com o mesmo resultado do SOMASE) e a tabela **por consultor**.
- **Ignorar as digitações do último dia:** caixa logo abaixo dos números. O último dia é a data de pagamento mais recente da extração (ex.: extraiu de 01 a 22 → dia 22). Marcada, tira da conta as propostas **digitadas** nesse dia; as **pagas** nesse dia que foram digitadas antes continuam. Vale para a tela, o Copiar produção e o Excel (o título do Excel avisa). A escolha fica lembrada no navegador de cada pessoa e não apaga nada do que foi enviado: é só desmarcar para voltar a contar.
- **Lojas Joy:** a produção de cada loja Joy é a do fera responsável, igual à tabela de consultores da planilha. Joy São Gonçalo = Thamires Aranha Mota, Joy Barra do Piraí = Luiz Felipe de Souza Oliveira, Joy Campo Grande = Elaine Vieira Ferreira Soares e Joy São Francisco = Kemilly Andrade Ramos Chiapani. A produção de cada loja Joy **sai da franquia onde ela aparece no portal** (Joy São Gonçalo sai de Niterói Fonseca, Joy Barra do Piraí de Valença, Joy Campo Grande de Campo Grande Norte, Joy São Francisco de São Fidelis), para não contar duas vezes. A tabela de franquias mostra o "Total das franquias" já sem as lojas Joy, e a tabela Lojas Joy mostra o "Total geral" (franquias + lojas Joy). O Copiar produção e o Excel seguem a mesma regra.
- **Copiar produção:** copia os valores das 23 franquias, na ordem da planilha, prontos para colar no Excel.
- **Baixar Excel:** aba "Acumulado CNC" (franquias, lojas Joy e consultores, com fórmulas SOMASE/CONT.SE) e aba "Base" com as propostas.
- **Limpar:** apaga o acumulado enviado.
- **Buscar no DNA agora (robô):** o próprio servidor do site entra no DNA (login do portal franqueado, o mesmo da tela de login), exporta o relatório de **propostas pagas** de Crédito na Conta do mês e atualiza o acumulado. Até o dia 16 ele busca do dia 01 até hoje; depois do dia 16, busca de 01 a 16 e de 17 até hoje, igual à extração manual. O que veio do DNA substitui os dias consultados, então uma proposta que sumiu do portal sai do acumulado. Só superintendente e Master veem o botão.
- **Login do DNA:** a cada busca, o site pede o **usuário e a senha do DNA**. A senha é usada só naquela busca e **não fica guardada** em lugar nenhum: quando ela mudar no DNA, é só digitar a nova. O usuário fica lembrado no navegador para a próxima vez. Não precisa mexer no `config.php`.
- **Favorito "★ Enviar CNC" (recomendado, porque o login do DNA tem reCAPTCHA):** um botão na barra de favoritos do Chrome que manda as Propostas Pagas do mês para o Acumulado CNC. Para criar (uma vez): no Acumulado CNC, clique em **★ Enviar CNC**, informe o seu usuário do DNA, clique em **Gerar meu favorito** e arraste o botão para a barra de favoritos (Ctrl+Shift+B mostra a barra). Para usar: entre no DNA normalmente (resolvendo o reCAPTCHA) e clique no favorito. Ele exporta as propostas pagas do mês (01 a 16 e 17 até hoje) com a sua sessão do DNA e abre uma aba com a confirmação. Nenhuma senha fica guardada. O favorito é **pessoal**: não compartilhe; gerar um novo "★ Enviar CNC" invalida o anterior (o "★ Enviar Digitadas" continua valendo); só funciona para superintendente e Master ativos.
- **Se o robô der erro:** a mensagem diz o motivo (senha recusada pelo DNA, portal fora do ar, portal bloqueou o acesso do servidor etc.). Enquanto isso, o envio do CSV pelo botão **Enviar extração** continua funcionando normalmente.
- **Dados guardados:** o sistema não guarda o nome do cliente, só data, proposta, loja, consultor, produto, origem e valor.
- **Franquias:** a lista das 23 franquias vem da planilha. Uma franquia nova que apareça no CSV entra no fim da tabela, com o aviso "fora da lista".
## Parcial MIX

A aba **Parcial MIX** (no menu **Parcial**) mostra a Produção MIX com a mesma classificação e as mesmas cores da planilha Racional de metas (e do script `publicar_producao_mix.py`).

- **Quem atualiza:** o superintendente e o Master, pelo botão **Atualizar parcial (.xlsx)**. Abra a planilha no Excel, **salve** (o sistema lê os valores que o Excel guarda ao salvar) e escolha o arquivo. O nome do arquivo pode mudar todo mês.
- O sistema lê a aba **Geral produtos**, colunas **CY a DH**: o quadro dos coordenadores (cabeçalho na linha 3) e o das lojas (cabeçalho na linha 10, até a linha **Total**). Dias úteis em **E1** e dias passados em **G1**. Se entrar loja nova no quadro, ela é lida sozinha, desde que fique acima da linha Total.
- Antes de publicar aparece uma prévia; ao confirmar, a parcial vale para todos na hora. O sistema guarda **só a versão atual**: a cada atualização, a anterior é apagada, para não acumular no banco (vale para todas as parciais).
- **Baixar Excel (.xlsx):** superintendente e Master baixam a parcial colorida, com uma aba geral e uma aba com um bloco por regional.
- **Quem vê o quê:** superintendente e Master veem a parcial geral (com filtro por regional). Regional, supervisor, fera e estagiário veem **só a regional da loja deles** (pelo código da regional, ex.: RJ1). O filtro é feito no servidor.
- O código da regional cadastrado no sistema precisa ser igual ao da coluna Regional da planilha (RJ1, RJ2, RJ3, SP).
- Cores: azul com letra branca = meta batida; letra azul com Projeção azul = projeção acima de 100%; letra preta = acima da projeção da empresa; letra vermelha com Projeção vermelha = abaixo da projeção da empresa; célula vermelha = produto zerado. Ranking pela Projeção.

## Desafio do dia

A aba **Desafio do dia** (no menu **Parcial**) mostra o ranking CNC da aba **Visão CNC** da planilha Racional de metas, com as mesmas regras do script `desafio_do_dia.py`.

- **Quem atualiza:** o superintendente e o Master, pelo botão **Atualizar desafio (.xlsx)**. Abra a planilha no Excel e **salve** antes de escolher o arquivo.
- O sistema lê as colunas **B a I** (Regional, Coordenadora/Time, Meta, Acumulado, % Projeção, Cresce???, Diária e Desafio da ELITE): coordenadoras a partir da linha 4 (cabeçalho na linha 3) e times a partir da linha 11 (cabeçalho na linha 10), até a linha **Total**.
- Ranking pela **% Projeção**, do maior para o menor.
- Cores: bateu a meta (Acumulado maior que a Meta) = linha azul-escuro com letra branca; % Projeção zerada = linha vermelha com letra branca; % Projeção acima de 100% = letra azul e célula da projeção azul; abaixo da projeção da empresa (linha Total) = letra vermelha e célula da projeção vermelha. **Cresce???**: azul se positivo, vermelho se negativo.
- **Baixar Excel (.xlsx):** superintendente e Master baixam o mesmo arquivo que o script gerava: aba **Desafio do Dia** (coordenadoras + times + Total) e aba **Regionais** (um bloco de times por regional).
- **Quem vê o quê:** igual à Parcial MIX. Superintendente e Master veem tudo, com filtro por regional; os demais veem só a regional da loja deles.

## Parcial CNC

A aba **Parcial CNC** (no menu **Parcial**) mostra a Visão CNC ranqueada, com as mesmas regras do script `visao_cnc.py`.

- **Quem atualiza:** o superintendente e o Master, pelo botão **Atualizar parcial CNC (.xlsx)**. Atualize a planilha no Excel e **salve** antes de escolher o arquivo.
- O sistema lê a aba **Visão CNC**: Regional (B), nome (C) e as colunas **H a M** (Diária, Desafio da ELITE, Digitadas, Aprovadas, % Diária e % Parcial da ELITE). Coordenadoras a partir da linha 4, times a partir da linha 11, até a linha **Total**.
- Ranking: coordenadoras por % Parcial da ELITE, depois % Diária e Aprovadas; times por % Diária, depois % Parcial da ELITE, Aprovadas e Digitadas.
- Cores iguais às do script (sempre comparando com o total da empresa), com um ajuste: quando o time digitou acima da diária mas não teve aprovação, **Aprovadas**, **% Diária** e **% Parcial da ELITE** ficam com fundo vermelho e letra branca. O título mostra a hora da publicação: "CNC às 13:55". Na visão de uma regional ("CNC RJ1 às 13:55"), a última linha é o **Total RJ1** (a linha da coordenadora).
- **Corte pelo horário (no lugar do "abaixo da empresa"):** a linha fica com **letra vermelha** quando o **% Diária** está abaixo do corte, e a célula do **% Parcial da ELITE** fica com fundo vermelho quando ela está abaixo do corte. O corte depende do horário da parcial (a hora em que foi publicada): **até 12:00 = 30%**, até 13:00 = 40%, até 14:00 = 50%, até 15:00 = 60%, até 16:00 = 70%, **até 17:00 (e depois) = 80%**. O corte aparece no topo da aba e na legenda. **Parcial de um dia anterior** (enviada pelas Digitadas do dia com um dia que não é o da publicação, ex.: "★ Enviar Digitadas dia anterior") usa a regra clássica: compara o % Diária e o % ELITE com os da empresa (linha Total), sem corte por horário. As outras cores (azul de meta, sem digitada e sem aprovada, digitou sem aprovação) continuam iguais.
- **Baixar Excel (.xlsx):** superintendente e Master baixam o mesmo arquivo que o script gerava (abas **Visão CNC** e **Regionais**), com os números arredondados como na imagem.
- **Quem vê o quê:** igual às outras parciais. Superintendente e Master veem tudo, com filtro por regional; os demais veem só a regional da loja deles, como na imagem do grupo de WhatsApp.

## Baldes

A aba **Baldes** (no menu **Parcial**) mostra a planilha Baldes com o mesmo visual da página joycred.com.br/baldes: os 4 totais no topo (Leads no CRM, CRM em carência, Campanhas disponível e realizado), as visões **CRM**, **CRM Carência** e **Campanhas** (Disponível, Realizado e % realizado), a matriz com tons de azul (clique no título de uma coluna para ordenar) e o filtro de **franquia**, que mostra as barras de uma loja só.

- **Quem vê:** só **regional e acima**. Supervisores, feras e estagiários não têm a aba (o servidor também recusa).
- O **regional** vê só as lojas da regional dele. O sistema liga cada franquia da planilha (ex.: "56034 - HELP! - RJ - NITERÓI - FONSECA") à loja pelo **código da loja** cadastrado em Usuários › Lojas. O total no topo passa a ser o da regional.
- **Coordenador de consignado, superintendente e Master** veem todas as franquias.
- **Quem atualiza:** superintendente e Master, pelo botão **Atualizar Baldes (.xlsx)**, com a planilha Baldes no modelo de sempre (abas CRM, CRM Carência, Campanha e Campanha realizada; cabeçalho na linha 1). A prévia avisa quais franquias não têm loja com código e regional no sistema: elas só aparecem para quem vê tudo.
- **Baixar Excel** e **Limpar última visão** para superintendente e Master. Como nas outras parciais, o sistema guarda só a versão atual e a aba se atualiza sozinha a cada 60 segundos.

## Sino de notificações

No canto superior direito fica o **sino**. Ele avisa só de três coisas: uma nova publicação da **Parcial MIX**, do **Desafio do dia** ou da **Parcial CNC**.

- O número vermelho no sino mostra quantas dessas parciais têm versão nova que a pessoa ainda não abriu. Clicar no sino abre a lista, com a data e hora de cada publicação; as novas aparecem marcadas.
- Clicar num item abre a parcial e marca como lida. Abrir a aba pelo menu lateral também marca. O botão **Marcar todas como lidas** zera o sino.
- O que cada pessoa já leu fica guardado no servidor, então vale em qualquer computador ou celular.
- Quando sai uma publicação nova com o site aberto, aparece um aviso rápido na tela e o sino atualiza sozinho (sem recarregar a página).
- Limpar a última visão de uma parcial tira ela do sino até a próxima publicação.

## Extração › Digitadas do dia

Substitui a planilha Extracao_parcial.xlsx (a parcial digitada e aprovada do dia, que alimenta a Parcial CNC). Só superintendente e Master.

- **Como enviar:** no DNA, abra **Principal › Propostas Digitadas** (Grupo Produto = Crédito na Conta), baixe o **relatório completo** (.csv) **duas vezes**: uma com **Proposta** marcado e outra com **Status** marcado. Clique em **Enviar extração (.csv)** e escolha os dois arquivos de uma vez (não precisa filtrar nada no Excel). Cada envio substitui o anterior. A data da parcial é a data de implantação mais recente. Não precisa trocar ponto por vírgula.
- **As contas (iguais às fórmulas da planilha Extracao_parcial):** **digitação** = propostas digitadas no dia que não foram canceladas nem negadas (Pendente, Análise, Em Processamento, Paga ou Aprovada), pelo valor líquido digitado + seguro digitado. **Aprovação** = propostas digitadas no dia que estão Pagas ou Aprovadas **mais** as digitadas em outro dia que estão Pagas ou Aprovadas com **Data Status** (a última mudança da proposta) no dia, pelo valor líquido aprovado + seguro aprovado. Quando a mesma proposta vem diferente nas duas extrações (o DNA às vezes mostra "Aprovada" numa e "Em Processamento" na outra), vale a extração por Proposta, como na planilha. Só entram Crédito na Conta digitado no Portal de Vendas help!. Conferido com a planilha de 07/10 16:23: R$ 129.160,76 digitado e R$ 88.398,91 aprovado, iguais em todas as franquias e lojas Joy.
- **De onde vêm as digitadas em outro dia:** da extração por **Status**. O favorito **★ Enviar Digitadas**, o **⟳ Envio automático** e o **Buscar no DNA agora** já fazem as duas extrações. Se só vier a extração por Proposta, a tela avisa que elas estão faltando.
- **Na tela:** os times como na Visão CNC: cada franquia **sem** as lojas Joy e cada loja Joy como um time (pelo fera responsável).
- **Copiar digitação / Copiar aprovação:** copiam os valores das 23 franquias **com** as lojas Joy (como a planilha), na ordem da planilha, porque a Racional de metas já desconta as lojas Joy.
- **Baixar Excel:** franquias (como a planilha), lojas Joy e a aba Base, com fórmulas.
- **Escolher o dia da extração:** dá para fazer a parcial de qualquer dia (hoje ou um dia que já passou):
  - **Enviar extração (.csv):** depois de escolher os arquivos, o campo **Dia da extração** já vem com o dia dos arquivos; mude se for de outro dia. A prévia avisa se nenhuma proposta do arquivo foi digitada no dia escolhido.
  - **★ Enviar Digitadas:** ao clicar no favorito dentro do DNA, ele pergunta o dia (dd/mm/aaaa), já preenchido com hoje: aperte Enter para hoje ou digite outro dia. Quem tem o favorito antigo precisa gerar de novo para ter essa pergunta.
  - **Buscar no DNA agora:** a janela tem o campo **Dia das Digitadas do dia** (vem com hoje). O Acumulado CNC continua sendo sempre o mês atual até hoje.
  - O **⟳ Envio automático** é sempre de hoje.
- **Favorito "★ Enviar Digitadas dia anterior":** igual ao ★ Enviar Digitadas, mas sempre busca o **dia anterior** (ontem, pelo calendário) e não pergunta nada. Ele faz as duas extrações (por Proposta e por Status) e grava como Digitadas do dia de ontem. Para criar: nas Digitadas do dia, clique em **★ Enviar Digitadas dia anterior**, informe o usuário do DNA, clique em **Gerar meu favorito** e arraste para a barra de favoritos. Tem a sua própria chave: gerar este não invalida os outros favoritos. Na segunda-feira, ele pega o domingo; para pegar a sexta ou o sábado, use o ★ Enviar Digitadas e digite o dia.
- **Favorito "★ Enviar Digitadas" e robô:** nas Digitadas do dia, o botão **★ Enviar Digitadas** gera um segundo favorito, separado do "★ Enviar CNC", que manda só o relatório completo das Propostas Digitadas de hoje (cada um tem a sua chave: gerar um não invalida o outro). O botão **Buscar no DNA agora** traz os dois relatórios de uma vez.
- **Dados guardados:** o sistema não guarda nome, CPF nem matrícula dos clientes.

## Envio automático (favorito que trabalha sozinho)

Na aba **Extração › Digitadas do dia**, o botão **⟳ Envio automático** gera um terceiro favorito (com a sua própria chave, separado do ★ Enviar CNC e do ★ Enviar Digitadas).

- **Como usar:** de manhã, entre no DNA normalmente (com o reCAPTCHA) e clique no favorito **★ Envio automático** uma vez. Na hora e depois a cada intervalo escolhido (15, 20, 30, 45 ou 60 minutos), ele exporta as Propostas Pagas do mês (Acumulado CNC) e as Propostas Digitadas de hoje por Proposta e por Status (Digitadas do dia) e manda para o site.
- **Aviso na tela do DNA:** um quadro no canto inferior direito mostra o último envio e o horário do próximo (verde = enviado; amarelo = o DNA falhou e ele tenta de novo no próximo horário; vermelho = parou).
- **Deixe a aba do DNA aberta** (pode usar outras abas e programas). Clicar no favorito de novo desliga. Se a sessão do DNA cair, ele para e avisa: entre de novo e ligue outra vez.
- **A Parcial CNC não é publicada sozinha:** continue usando o botão laranja **Enviar parcial para o time**.
- **O site precisa abrir com https://** (o DNA é https e o navegador bloqueia o envio para um site sem https). Se o endereço da Agenda ainda abrir com http://, ative o SSL grátis na Hostinger e apague o "#" das três linhas do final do `.htaccess`.

## Principal › Reconquista

Aba dentro de **Principal**. Todos veem a aba, menos o coordenador de consignado (liberada para supervisores e feras em 08/10/2026). Quem vê o quê:
- **Superintendente e Master:** todas as adesões. Só eles enviam e apagam a base.
- **Regional:** as adesões das franquias das lojas da regional dele (lojas ligadas a ele na aba Usuários, com o código da franquia).
- **Supervisor:** as adesões da franquia da loja dele.
- **Fera e estagiário:** a lista da **loja dele** (todos os cadastrados na loja veem as mesmas adesões ainda sem dono) e as adesões que **ele pegou**. Quando um fera registra o **primeiro contato** de uma adesão, o cliente **fica só com ele**: some da lista dos outros feras da loja.
- O coordenador de consignado não vê a aba.

**Lojas satélite (Joy):** as adesões das lojas Joy vêm do DNA com a franquia-mãe. O site separa assim:
- **Joy São Gonçalo** (mãe: Niterói Fonseca, 56034) e **Joy Campo Grande** (mãe: 56677) são **separadas pelo consultor**: a adesão em que o último consultor (coluna R) é alguém **cadastrado na loja Joy** (aba Usuários: ligado à loja Joy ou ao supervisor dela; vale também para quem já foi desligado) é **só da loja Joy**; as outras ficam com a franquia-mãe. Vale o cadastro: quem está cadastrado na franquia-mãe fica com as adesões na franquia-mãe (ex.: a Thamires Aranha Mota está cadastrada em Niterói, então as adesões dela ficam em Niterói e ela vê a lista de Niterói). Exceção: as adesões em que a **Elaine Vieira Ferreira Soares**, a **Erika do Nascimento Santana de Faria**, a **Rhaiara Basilio Nascimento** ou o **Lucian Guedes Dutra** (ex-fera da Joy Campo Grande) é o último consultor vão **sempre para a Joy Campo Grande** (desde que a loja Joy Campo Grande esteja cadastrada); elas aparecem na lista de quem está cadastrado na Joy Campo Grande (ex.: a Elaine).
- **Joy Barra do Piraí** (mãe: Valença, 55741) e **Joy São Francisco** (mãe: São Fidelis, 56002) têm a **base compartilhada**: as adesões aparecem iguais na lista da franquia-mãe e da loja Joy (supervisores, regionais e feras das duas lojas). O fera (de qualquer uma das duas lojas) que fizer o primeiro contato fica com o cliente.
- A loja Joy é achada no cadastro de lojas pelo nome ("Joy" + a cidade, ex.: "Joy Campo Grande"). Se a loja Joy não estiver cadastrada assim, as adesões ficam só com a franquia-mãe.
- **Campo Grande Norte (56677)** do DNA é a loja **"Rio de Janeiro - Campo Grande"** do cadastro (vale pelo nome, mesmo sem código cadastrado).
- Na lista, a loja da adesão aparece como "Joy Campo Grande" (só da Joy) ou "RJ - VALENÇA + Joy Barra do Piraí" (compartilhada); o filtro Loja e o Excel seguem o mesmo nome.

**Quem fica com o cliente (não precisa dividir):** todo mundo cadastrado na loja vê a lista da loja. O fera que registrar o **primeiro contato** de uma adesão **pega o cliente**: a adesão passa a ser dele (aparece "Resp.: nome") e some da lista dos outros feras. Só o **supervisor ou um superior** pode **transferir**, na ficha da adesão, no campo **Responsável** (lista separada por loja): o **supervisor** transfere para alguém da loja dele; o **regional**, para um consultor, estagiário ou **supervisor de qualquer loja da regional dele**; o **superintendente e o Master**, para um consultor, estagiário ou supervisor de qualquer loja. "Sem responsável" devolve a adesão para a lista da loja. Também dá para transferir para um regional (a adesão passa a aparecer para o regional que recebeu). Quando a adesão é transferida para alguém de outra loja, ela passa a aparecer também para o supervisor e o regional dessa loja (e para a pessoa que recebeu). Na lista, o supervisor e os superiores têm o filtro **Responsável**. Uma base nova não muda o responsável das adesões que continuam.

- **Enviar base (.xlsx):** escolha a planilha da Reconquista do DNA (aba Export, a mesma da Base_reconquista). Entram as adesões **elegíveis** e também as **não elegíveis** (flag_elegibilidade); a lista abre nas elegíveis e o filtro **Elegibilidade** mostra as não elegíveis (com a etiqueta "Não elegível") ou todas. O Excel tem a coluna Elegibilidade e a evolução das bases mostra quantas não elegíveis vieram em cada envio. De cada adesão o site guarda: adesão, matrícula, data em que saiu (dt_fim_relacionamento), produto (de_subproduto), dias de atraso (coluna Z), faixa de atraso (coluna AA), quantas vezes saiu (coluna AC), link de aceite (coluna AD), último consultor que falou com o cliente (coluna R), loja, status da reconquista no DNA, situação do contrato e saldo. Cada envio atualiza as adesões que já estão no sistema (os contatos continuam) e traz as novas; as que não vierem na base nova saem da lista, mas ficam guardadas com os contatos.
- **Bases guardadas e evolução:** cada base enviada fica guardada no banco. O quadro **Evolução das bases** (superintendente e Master) mostra, para cada envio, quantas adesões elegíveis vieram e quantas estavam Sem reconquista, Promessa e Efetivada, com a diferença para a base anterior, e quantas entraram e saíram.
- **Apagar última base:** botão vermelho (superintendente e Master). Abre uma confirmação; ao confirmar, a última base é apagada e a lista volta a ser a da base anterior. Os contatos registrados não são apagados.
- **Telefone obrigatório:** ao registrar um contato numa adesão que ainda não tem telefone (nem de contato anterior, nem da carteira ou da Agenda pelo CPF), é obrigatório informar um telefone com DDD. Se a adesão já tem telefone, o campo é opcional (para quando o cliente passa outro número). O telefone informado no contato mais recente passa a ser o telefone da adesão.
- **Contatos e fases:** funciona como as fases da agenda. Em cada adesão, **+ Contato** registra data, canal (WhatsApp, Ligação ou Presencial; na Reconquista não tem Help Liga!), resultado, próximo contato e observação. Cada contato atendido sobe uma fase; "Não atendeu" fica registrado, mas não sobe. Além dos resultados de sempre, tem a opção **Gerou promessa**: ao escolher, é obrigatório informar o **número de protocolo** (só números). Ele aparece no histórico de contatos da adesão e na coluna "Número de protocolo" dos Excel (Reconquista e Relatório › Reconquista).
- **Retornos (como a Agenda de retornos):** no topo ficam os quadros **Atrasados**, **Para hoje**, **Próximos 7 dias**, **Contatos feitos hoje** e **Contatos a fazer** (adesões da lista que ainda não tiveram nenhum contato; como a base é finita, mostra quanto falta), que funcionam como filtro (clique para ver só aquela lista, clique de novo ou em "Ver tudo" para voltar). Eles contam pelo **próximo contato** marcado no último contato de cada adesão. Em **Meus retornos** (o padrão) contam só as adesões em que o último contato foi feito por você, para cada pessoa lembrar dos seus retornos; em **Todos**, os de todo mundo. O número de atrasados seus aparece ao lado do nome da aba Reconquista, como na Agenda.
- **Lista:** mostra a adesão, o produto, quando saiu e quantas vezes, os dias e a faixa de atraso, o último consultor e a loja, o status no DNA, a fase com o último resultado e o próximo contato. Os botões **Link de aceite** (abre em outra aba) e **Copiar** (para mandar ao cliente) ficam ao lado da adesão. Clicando no número da adesão abre a ficha com todos os dados e o histórico de contatos (quem registrou pode apagar o próprio contato).
- **Viraram promessa de pagamento:** o sexto quadro, **Viraram promessa**, funciona como os outros (clique para ver a lista dessas adesões, clique de novo para voltar) e mostra quantas das adesões contatadas viraram **promessa de pagamento**: as que tiveram um contato registrado como **Gerou promessa** (entram na hora, sem esperar o DNA) e as que estão com status Promessa ou Efetivada na última base enviada. Cada adesão conta uma vez só. O contato criado por uma inserção manual não conta aqui de novo (ela já conta como manual). Na lista, o status de cada uma (Promessa ou Efetivada) aparece na coluna do DNA. Em **Meus retornos** conta só as adesões em que o último contato foi seu; em **Todos**, todas as contatadas. O crédito é de quem fez o último contato.
- **Só "Sem reconquista":** a lista mostra apenas as adesões que estão com status **Sem reconquista** no DNA. As que estão em Promessa ou Efetivada continuam guardadas (aparecem na evolução das bases), mas não na lista nem no Excel; por isso não existe mais o filtro de status.
- **Filtros:** busca por adesão, matrícula, cliente, CPF, consultor ou loja; cliente encontrado na Base DNA (com ou sem telefone); loja; produto; faixa de atraso; fase; último resultado; próximo contato (hoje, atrasados, próximos dias). Os quadros "Retornos para hoje" e "Retornos atrasados" também filtram.
- **Baixar Excel (.xlsx):** as adesões da lista (com os filtros da tela) e uma aba com os contatos.

## Relatório › Reconquista

Ao lado de **Regional** e **Todas as lojas** (para supervisor e regional: ao lado de **Minha loja**/**Regional**) fica a aba **Reconquista**, com o relatório dos contatos da Reconquista no período escolhido, dentro do que cada um vê na Reconquista.
- **Quadros:** contatos no período (e quantas adesões foram contatadas, inclusive as que já saíram da lista por terem virado promessa), canais (WhatsApp, Ligação, Presencial), quantas **viraram promessa de pagamento no DNA** (Promessa e Efetivada) e quantos contatos tiveram "Gerou promessa", e quantos contatos faltam fazer (adesões elegíveis "Sem reconquista" sem nenhum contato), com os retornos atrasados.
- **Tabela por loja e por fera:** Adesões e A fazer (da base de agora), Contatos, canais, Atendidos (contatos que não foram "Não atendeu"), Adesões contatadas, Gerou promessa (contatos com esse resultado), **Viraram promessa (DNA)** (adesões contatadas no período que estão em Promessa ou Efetivada na última base; conta para quem fez o último contato do período), % virou promessa, Previstos hoje e Atrasados. Cada contato conta na loja de quem fez; ao lado do fera aparece de quantas adesões ele é responsável. Franquias da base sem loja cadastrada aparecem como "(loja não cadastrada)". Nas lojas Joy com base compartilhada, a mesma adesão conta na franquia-mãe e na Joy.
- **Baixar Excel (.xlsx):** aba "Reconquista" com a tabela (lojas, feras e total, com Viraram promessa (DNA), Efetivadas e % virou promessa em fórmula) e aba "Contatos" com cada contato do período (adesão, status no DNA, cliente, loja, quem fez, canal, resultado, próximo contato e observação).

## Extração › Base DNA

Guarda no banco do site as **propostas digitadas de Crédito na Conta** do DNA (relatório completo de Propostas Digitadas), de 2019 até hoje, para cruzar com a **Reconquista** e achar o cliente. Só superintendente e Master.

- **Favorito ★ Base DNA:** na aba, clique em **★ Base DNA**, informe o usuário do DNA, gere o favorito e arraste para a barra de favoritos. Dentro do DNA (logado), clique no favorito: ele pergunta até qual data buscar (na primeira vez, **01/01/2019**) e exporta o relatório completo de Crédito na Conta **de 30 em 30 dias**, de hoje para trás, mandando cada período para o site. Um aviso no canto da tela do DNA mostra o andamento. Deixe a aba do DNA aberta até terminar. Clicar no favorito de novo para; clicando depois, ele pergunta se quer continuar de onde parou. Se 12 períodos seguidos (mais de um ano atrás) vierem vazios, ele entende que chegou na digitação mais antiga e termina. Nas próximas vezes, ele já sugere buscar só o último mês. Funciona com o site em https.
- **Enviar CSV:** para mandar arquivos baixados à mão do DNA (relatório completo de Propostas Digitadas), um ou vários de uma vez.
- **O que fica guardado de cada proposta:** número da proposta (ADE), data de digitação, cliente, CPF, matrícula, produto, loja, fera, situação, status e valor líquido. A mesma proposta enviada de novo só é atualizada.
- **Cruzamento com a Reconquista:** cada adesão da Reconquista é ligada à proposta de mesmo número (ADE); se não achar, pela matrícula (a proposta mais recente). Daí vêm o **nome** e o **CPF** do cliente e, pelo CPF, o **telefone** (carteira da empresa ou último contato na Agenda). Na Reconquista, aparecem embaixo da adesão, com os botões **Ligar** e **WhatsApp**, e há o filtro "Cliente (Base DNA)". A aba Base DNA mostra quantas adesões da Reconquista já têm cliente.
- **Cruzamento com as fases da Agenda:** com o CPF, a Reconquista também mostra se o cliente **já está na Agenda** (etiqueta "Na Agenda" com a fase, o fera e a data do último contato). Na ficha da adesão aparece o aviso com o link para abrir a ficha do cliente. O filtro "Cliente" tem as opções "Já está na Agenda (fases)" e "Encontrado, mas fora da Agenda".
- **Buscar na base:** por CPF, proposta (ADE), matrícula ou nome do cliente.
- **Privacidade:** os dados dos clientes ficam só no banco do site e só superintendente e Master veem.

## Extração › Número mágico

Na aba **Extração › Número mágico** (superintendente e Master) aparece o número mágico do mês por loja e por fera, com a mesma cara da planilha de Planejamento (abas **Acompanhamento** e **Acompanhamento FERAS**): cabeçalho preto, Desafio em amarelo, Diária em azul e linha de total preta.

- **O que é número mágico:** tudo que **não é refin** no Crédito na Conta. No relatório de propostas pagas, **Super Conta BMG - INSS**, **Novo**, **Fideliza 12 Mais** e **Histórico Menor 12 Meses** são número mágico (contrato novo); **Refinanciamento** e **Refin Mesma PMT** não são. "Super conta" = Super Conta BMG - INSS; "Novo + Inativo" = **Novo + Fideliza 12 Mais + Histórico Menor 12 Meses** (o card "Novo + Inativo" mostra quanto veio de cada um). Qualquer produto novo que não tenha "refin" no nome também conta como número mágico.
- **De onde vem a produção:** do **Acumulado CNC** (o mesmo envio de lá: favorito ★ Enviar CNC, Envio automático, robô ou CSV). A opção "Ignorar as digitações do último dia" vale aqui também. As lojas Joy são times próprios e saem da franquia onde aparecem no portal.
- **De onde vêm as metas:** clique em **Enviar planejamento (.xlsx)** e escolha a planilha de Planejamento do mês. Da aba Acompanhamento vêm as coordenadoras, os times (coluna A: franquia ou fera da loja Joy), o **Desafio** de cada time e os **dias úteis** (célula ao lado do quadro das coordenadoras; dá para mudar antes de salvar). Da aba Acompanhamento FERAS vêm as feras (nome completo, time e apelido), o **Desafio NM** e o **Desafio CNC**. Cada envio substitui o anterior; **Limpar planejamento** apaga só as metas.
- **Visão Feras:** mostra Total NM, Total CNC, Desafio NM, Desafio CNC, Diária NM e Projeção % NM e % CNC (as colunas de quantidade e de R$ Superconta / Novo + Inativo ficam só na visão Lojas, por enquanto).
- **Total NM e Total CNC digitados à mão:** nas feras dos times **Valença, Barra do Piraí, Niterói, São Gonçalo, São Fidelis, São Francisco, Campo Grande e Joy Campo Grande**, essas duas colunas não vêm do portal: aparecem como campos para digitar (fundo laranja-claro). Digite o valor (ex.: 3.250,50) e aperte Enter ou Tab; fica salvo no site para todos que veem a aba, e a Diária e as projeções recalculam. Passando o mouse, aparece o valor que veio do portal. Os valores continuam quando você envia de novo o planejamento do mesmo mês. No Excel, essas células saem em laranja-claro.
- **São Francisco digitado à mão (visão Lojas):** na linha **São Francisco** os cinco números (Quantidade super conta, Quantidade Novo + Inativo, Total R$ Superconta, Total R$ Novo + Inativo e TOTAL NÚMERO MÁGICO) são campos para digitar (célula branca com borda; digite e aperte Enter ou Tab; aceita 1.500 ou 1.500,00). Em branco, vale o número do portal, que aparece em cinza dentro do campo. O TOTAL NÚMERO MÁGICO em branco é Super conta + Novo + Inativo. O que for digitado **sai de São Fidelis**: São Fidelis passa a ser a franquia 56002 inteira do portal (São Fidelis + São Francisco) menos o digitado em São Francisco, então o total da regional e o total geral não mudam. Os valores ficam guardados no site e continuam quando o planejamento do mesmo mês é enviado de novo. No Excel, essas células saem em laranja-claro.
- **Tirar uma fera da visão Feras:** clique no **×** ao lado do nome. Ela some da tabela e do Excel e fica listada embaixo da tabela ("Fora da visão Feras"), com o link **voltar** para trazer de volta. Vale para todos que veem a aba e continua quando o planejamento é enviado de novo. Já vêm fora: Livia (São Francisco) e Thamires (Joy São Gonçalo). A produção delas continua contando na visão Lojas.
- **Feras:** a produção é ligada pelo nome completo (o portal manda primeiro e último nome) ou, quando a planilha só tem o apelido, pelo primeiro nome dentro do mesmo time. Quem produziu e não está na aba Acompanhamento FERAS aparece no fim do time com a etiqueta "fora do planejamento" (sem desafio).
- **Contas (iguais às da planilha):** Diária = (Desafio − NM) ÷ dias que faltam; Atg % = NM ÷ Desafio; Projeção $ = NM ÷ dias percorridos × dias úteis; Projeção % NM e CNC = projeção ÷ desafio. **Dias percorridos** = dias de segunda a sexta com pagamento no Acumulado CNC (feriado não tem pagamento, então não conta).
- **Baixar Excel (.xlsx):** gera as abas "Acompanhamento" e "Acompanhamento FERAS" no mesmo visual, com fórmulas. As células amarelas (desafios e dias percorridos) podem ser mudadas no arquivo e o resto recalcula.

## Enviar parcial para o time (Parcial CNC direto das Digitadas do dia)

Na aba **Extração › Digitadas do dia**, o botão laranja **Enviar parcial para o time** monta a **Parcial CNC** com as digitadas do dia e publica para todos (com aviso no sino), sem colar nada na Racional nem rodar o visao_cnc.py. Só superintendente e Master.

- **De onde vêm as metas:** do **Desafio do dia** (Parcial › Desafio do dia › Atualizar desafio), com a mesma Racional de sempre. De cada time vêm a **Diária** e o **Desafio da ELITE** já calculados pela Racional (com a meta do mês, o acumulado e os dias) e a coluna A da Visão CNC (franquia ou fera), que diz de qual time é cada proposta. Não precisa enviar a Racional de novo. Se o Desafio do dia foi publicado antes desta versão do site, envie a Racional de novo no Desafio do dia uma vez.
- **As contas (iguais à Visão CNC):** Digitadas e Aprovadas vêm das Digitadas do dia; % Diária = Aprovadas ÷ Diária; % Parcial da ELITE = Aprovadas ÷ Desafio. As coordenadoras usam a Diária e o Desafio da própria Racional e somam as digitadas e aprovadas dos times da regional. Os times de fera (lojas Joy, Recreio…) saem da franquia onde estão. Conferido com a Racional de outubro: os 28 times, as 4 coordenadoras e o total batem centavo por centavo.
- **Prévia:** a janela mostra a parcial com o mesmo ranking e as mesmas cores antes de enviar e avisa se o Desafio do dia é de outro dia. A parcial só é publicada quando você clica em **Enviar parcial para o time** e substitui a Parcial CNC atual.

- **Lojas Joy na parcial:** a produção do fera responsável de cada loja Joy (lista das lojas Joy do sistema) vai sempre para o time da loja Joy, mesmo que a coluna A da Racional tenha outro nome. Ex.: na Racional, a linha **São Francisco** está com LIVIA FERREIRA FRANCO PEREIRA na coluna A; tudo que vem da **KEMILLY ANDRADE RAMOS CHIAPINI** vai para São Francisco (Joy São Francisco do Itabapoana) e a produção da Livia fica na franquia onde ela digita (São Fidelis). O mesmo vale no Número mágico.

## Limpar última visão (parciais)

Em todas as parciais, o superintendente e o Master têm o botão **Limpar última visão**: ele apaga a versão publicada (por exemplo, uma planilha errada) e a aba fica vazia até a próxima publicação, já que o sistema não guarda versões antigas. O sistema pede confirmação e não dá para desfazer.

## Oportunidade perdida

Na **Agenda de retornos**, à esquerda de **Inserção manual**, fica o botão **Oportunidade perdida** (todos os níveis têm). Ao clicar, a pessoa escolhe o tipo, **Inativo**, **Super conta** ou **Refin**, e preenche os dados do cliente: CPF, nome, telefone (obrigatório), **valor do contrato** (obrigatório), **motivo da recusa** (obrigatório: **RD** ou **Bancos que não trabalhamos**), observação e, para quem tem equipe, o fera responsável. A **Data da inserção** é sempre a de hoje e não pode ser alterada. Não há canal, resultado nem próximo contato.

O registro **não é um contato**: não entra nas fases, na agenda nem nos números do Relatório. Os registros ficam na aba **Oportunidades perdidas**, com filtro por data de inserção, tipo, motivo da recusa, pessoa e busca por CPF ou nome, e com o valor do contrato de cada uma, a soma dos valores da lista e os botões Ligar e WhatsApp. Registros feitos antes de o valor ser obrigatório aparecem com o botão **Informar valor** (e o resumo mostra quantos estão sem valor): quem enxerga o registro informa o valor **uma única vez**, e depois ele não pode mais ser alterado. Os registros novos já nascem com valor e também não têm como alterar. Os registros antigos ficam sem motivo da recusa. Cada pessoa vê os seus, e a hierarquia vê os da equipe.

**Cliente que está em uma fase:** na Agenda de retornos (em cada cliente) e na ficha do cliente há o botão **Oportunidade perdida**. Ele abre o mesmo formulário já com CPF, nome, telefone e fera do cliente. Ao salvar, o cliente **sai da fase e da agenda** e fica registrado em Oportunidades perdidas, com a fase em que estava ("Saiu da Fase 3"). Na ficha e na aba Contatos ele aparece com a etiqueta "Oportunidade perdida". Se depois ele voltar a ser atendido, o novo contato recomeça na Fase 1. O histórico de contatos não é apagado.

**Aviso de CPF:** ao digitar um CPF em **Novo contato**, **Inserção manual**, **Inserir contrato** ou **Oportunidade perdida**, se ele já estiver em Oportunidades perdidas aparece um aviso amarelo com o tipo, o motivo e a data. É só um aviso: o cadastro continua liberado.

**Baixar Excel (.xlsx):** regionais, superintendentes e o Master têm, no topo da aba Oportunidades perdidas, o botão **Baixar Excel (.xlsx)**. O arquivo traz regional, loja, fera, data de inserção, tipo, motivo da recusa, CPF, cliente, telefone, valor do contrato e observação, com filtro em cada coluna, e segue os filtros da tela. Como traz CPF e telefone, guarde com cuidado (LGPD).

## Inserção manual (clientes de outro sistema)

Na **Agenda de retornos**, ao lado esquerdo de **+ Novo contato**, fica o botão **Inserção manual**. Ele serve para trazer clientes que já estavam sendo atendidos no acompanhamento de vendas anterior, sem começar do zero. Todos os níveis têm o botão.

O formulário é o mesmo do novo contato (CPF, nome, telefone, canal, resultado, próximo contato e observação, e ADE e valor se o resultado for "Fechou"), com dois ajustes:
- **Fase em que o cliente já está** (obrigatória): Fase 1, 2, 3, 4 ou 5+. O cliente entra direto nessa fase, e o próximo contato atendido passa para a seguinte.
- A data pedida é a do **último contato** feito no sistema anterior.

A inserção manual aparece na ficha do cliente com a etiqueta "Inserção manual". Ela **não conta como contato feito** em "Contatos feitos hoje", na aba Equipe nem no Relatório, para não inflar os números. Se o CPF já estiver no sistema numa fase maior que a escolhida, vale a fase que já existe. As mesmas regras de CPF já cadastrado valem aqui.

## Contratos fechados

A aba **Contratos fechados** lista todos os contatos salvos com o resultado "Fechou". Cada pessoa vê os seus, e a hierarquia vê os seus e os de quem está abaixo.

Para cada contrato aparecem:
- a **data do fechamento**;
- o cliente, com CPF e telefone;
- a **ADE** e o **valor do contrato** (o total aparece no resumo do topo);
- a fase em que fechou, o canal e o fera;
- para supervisores e acima, o refin: a data a partir da qual ele pode ser feito, ou o botão **Marcar refin**.

**ADE e valor são obrigatórios:** ao salvar um contato com o resultado "Fechou" (ou ao inserir um contrato), o sistema pede a **ADE do contrato** e o **valor do contrato (R$)**. Sem eles, o contrato não é salvo. O valor é digitado só com números (os centavos entram sozinhos: 150000 vira 1.500,00). A ADE já vem preenchida na janela do refin. Contratos fechados antes desta atualização aparecem com "—" até alguém editar o contato e preencher.

**Inserir contrato:** o botão **+ Inserir contrato** registra um contrato fechado que não foi marcado como "Fechou" na hora. Basta informar o CPF, o nome, o telefone, a **data do fechamento**, o canal, a **ADE** e o **valor do contrato**. Se o CPF já existir, nome e telefone vêm preenchidos. Ao salvar, abre a janela opcional para marcar o refin.

**Baixar Excel (.xlsx):** superintendentes e o Master têm, no topo da aba, o botão **Baixar Excel (.xlsx)**. Ele baixa todos os dados dos contratos da lista: regional, loja, fera, data do fechamento, CPF, cliente, telefone, ADE e valor do contrato, fase no fechamento, canal, observação e, quando houver, o refin (data a partir da qual pode ser feito, ADE, parcelas e 1ª parcela), com filtro em cada coluna. O arquivo segue os filtros da tela: com as datas em branco, vêm todos os contratos fechados. Como traz CPF e telefone, guarde com cuidado (LGPD).

Dá para filtrar pela data do fechamento (Este mês, 30 dias, 90 dias, 12 meses ou datas livres), buscar por CPF ou nome, filtrar por pessoa e copiar para o Excel.

**Voltar para as fases:** se alguém marcou "Fechou" por engano, o link **Voltar para as fases**, embaixo da data, desfaz o fechamento.
- O contato continua registrado na mesma fase. Só o resultado muda para o que a pessoa escolher, por exemplo "Pediu retorno".
- Também dá para marcar o próximo contato. O cliente volta para a agenda, e o contato seguinte entra na fase seguinte.
- O motivo fica anotado na observação, e a mudança fica no histórico de alterações.
- Esse link só aparece no fechamento mais recente do cliente. Se o cliente já teve contatos depois, aparece "Novo ciclo iniciado".

**CPF livre depois do fechamento:** depois de um contrato fechado, o cliente pode ser trabalhado de novo, para um novo contrato ou um refin. O próximo contato com ele começa um **novo ciclo, na Fase 1**. Os contatos antigos continuam no histórico do cliente.

## "Não atendeu" não conta como contato feito

Contato marcado como **Não atendeu** fica salvo no histórico do cliente e aparece na lista da aba Contatos, mas **não soma** em nenhum total de contatos feitos:

- **Contatos feitos hoje**, na Agenda de retornos;
- o número de **contatos feitos** no topo da aba Contatos, que mostra ao lado quantos não atenderam, e a contagem por dia;
- a aba **Equipe**;
- o **Relatório** (contatos, média por fera, média da empresa, canais) e o Excel do relatório, incluindo a aba "Feras sem contato": um fera que só teve "Não atendeu" no período aparece ali.

Com o filtro de **próximo contato** na aba Contatos, todos continuam contando, porque ali o número é a previsão de retornos a fazer.

## Agenda de retornos

Os quatro quadros do topo (**Atrasados**, **Para hoje**, **Próximos 7 dias** e **Contatos feitos hoje**) funcionam como filtro. Clique num deles para ver só aquela lista; clique de novo, ou em "Ver tudo", para voltar a ver todas. "Contatos feitos hoje" mostra os contatos registrados no dia, do mais recente para o mais antigo. Essa contagem e essa lista consideram **só contatos de Fase 1**. Contatos das Fases 2 e 3, clientes "Sem fase" (que só tiveram tentativas sem resposta), "Não atendeu" e inserções manuais ficam salvos, mas não entram nesse quadro.

## Canal do contato

Todo contato tem que informar se o contato foi feito por **WhatsApp**, por **Ligação**, pelo **Help Liga!** ou **Presencial**. Sem isso, o contato não é salvo. O canal aparece na lista de contatos, na ficha do cliente, no "Copiar para o Excel" e no Relatório, e dá para filtrar por ele na aba Contatos.

Contatos registrados antes desta versão ficam sem canal. Se alguém editar um deles, o sistema pede o canal.

## Relatório

**Só contatos de Fase 1:** todos os números do Relatório (contatos, canais, clientes, fechou, conversão, média por fera e média da empresa) e o Excel do relatório contam **apenas os contatos de Fase 1**. Contatos das Fases 2 em diante não entram (continuam salvos e aparecem nas abas Contatos e Equipe). Na aba "Contatos" do Excel aparecem os contatos de Fase 1 e as tentativas "Não atendeu".

A aba **Relatório** aparece para supervisores, regionais, superintendentes e o Master. O **supervisor** vê só a loja e os feras dele; a **média da empresa** usada nas cores é sempre a da empresa toda (só o número, sem mostrar dados de outras equipes). Ela mostra a situação dos contatos por loja e por fera, num período escolhido (Hoje, Ontem, 7 dias, 30 dias, Este mês ou datas livres).

- **Visão da regional:** o regional vê as lojas da regional dele. O superintendente escolhe a regional. Dá para ver a regional inteira ou escolher **uma loja** no seletor de loja. A tabela mostra, para cada fera, os contatos no período, a média por dia, quantos foram por WhatsApp e por ligação, clientes contatados, quantos fecharam, a conversão, os retornos previstos para hoje e os atrasados. Cada loja tem uma linha com o total.
- **Visão de todas as lojas:** só para superintendente e Master. Mostra uma linha por loja, com a regional, o número de feras, os contatos, a média por fera, o canal, os fechamentos e os atrasados. Clicar numa loja abre a visão por fera daquela loja.

Clicar num fera abre a lista de contatos dele no mesmo período.

**Ranking das lojas:** nas duas visões (Regional e Todas as lojas), as lojas aparecem em ordem de ranking, com a posição (1º, 2º…): em cima a de maior **média por fera** (contatos da loja ÷ feras da loja ÷ dias do período; no período "Hoje", é só contatos ÷ feras). A média aparece numa etiqueta **azul** quando a loja bate a meta de 6 contatos por fera por dia e **vermelha** quando fica abaixo da média da empresa. Supervisores e estagiários não contam como feras; os contatos deles somam no total da loja, mas não na média.

**Baixar Excel (.xlsx):** regionais, superintendentes e o Master têm, no topo da aba Relatório, o botão **Baixar Excel (.xlsx)**. Ele gera um arquivo do Excel com o período e a seleção que estão na tela (regional e loja). O regional baixa só a regional dele. O visual é simples: cabeçalho preto com letra branca e o resto em fundo branco com letra preta. São quatro abas:
- **Relatório:** no topo, a **meta** (6 contatos por fera por dia, na célula D4, que pode ser alterada no próprio arquivo) e a **média da empresa** (contatos de todas as lojas ÷ feras ÷ dias do período). Depois, o **ranking das regionais** (código, responsável e os números), com o total. Todas as regionais cadastradas entram, mesmo as zeradas, no fim do ranking. Embaixo, o **ranking das lojas** pela média por fera (contatos da loja ÷ feras da loja ÷ dias), da maior para a menor, com o código da regional na frente (ex.: RJ2 · Niterói). A coluna **Situação** mostra "Bateu a meta" (linha em **azul-escuro**), "Abaixo da média" (abaixo da média da empresa, linha em **vermelho**) ou "Na média" (sem cor), sempre com letra branca nas linhas pintadas. As cores valem para regionais e lojas. Quem bate a meta fica azul mesmo se a média da empresa for maior que a meta. Todas as lojas cadastradas entram no ranking, mesmo as zeradas (sem contatos no período ou ainda sem equipe), que ficam no fim. A tabela de lojas tem filtro no cabeçalho;
- **Feras:** o ranking dos feras e estagiários, com posição (1º, 2º…), regional, loja, nível, contatos e média por dia, da maior média para a menor; supervisores ficam no fim, sem posição. Cada fera recebe a mesma Situação e as mesmas cores (azul quando bate a meta, vermelho quando fica abaixo da média da empresa). Supervisores ficam sem cor;
- **Feras sem contato:** todos os feras ativos que ficaram com **0 contatos** no período e na seleção baixados, com regional, loja, supervisor, **contatos** (sempre 0 nessa lista), **Não atendeu** (tentativas em que o cliente não atendeu, que não contam como contato), previstos para hoje e atrasados. Estagiários e supervisores não entram nessa lista.
- **Contatos:** cada contato do período, com Regional, Loja e Fera primeiro, e depois data, CPF, cliente, telefone, fase, canal, resultado, próximo contato e observação, com filtro em cada coluna.

As tabelas têm a coluna **Posição** (1º, 2º, 3º…), com a maior média em cima.

Na conta de feras entram só as pessoas com nível Fera. Os contatos de **supervisores e estagiários** somam no total da loja (coluna Contatos) e **entram na média**: a média é todos os contatos da loja ÷ nº de feras (estagiários e supervisores não contam no divisor). O mesmo vale para a média da empresa e para o Relatório no site. Para o ranking do dia, escolha **Hoje** no período antes de baixar: aí a média é exatamente contatos ÷ feras. Médias, conversão e Situação são fórmulas: ao mudar a meta na célula D4, as cores se ajustam sozinhas. Na impressão, as abas saem em folha deitada, cabendo na largura da página.

**Código da regional:** no cadastro de cada regional (aba Usuários), o Master preenche o **Código da regional**, por exemplo RJ1, RJ2, RJ3 ou SP. É esse código que aparece na frente das lojas no Excel e no filtro do Relatório. Se a regional ficar sem código, aparece o nome dela.

O arquivo é gerado no próprio navegador, sem passar por nenhum serviço externo. Como ele traz CPF e telefone de clientes, guarde e compartilhe com cuidado (LGPD).

As lojas vêm do cadastro feito pelo Master na aba Usuários. Pessoas sem loja aparecem como "Sem loja definida".

## Transferência de clientes

Supervisores, regionais, superintendentes e o Master podem mudar o responsável por um cliente a qualquer momento. A transferência pode ser para si mesmo ou para outra pessoa ativa da própria equipe. Ninguém consegue pegar clientes de outra equipe.

- **Um cliente:** na ficha do cliente, clique em **Transferir cliente**.
- **Vários clientes:** na aba **Transferências**, clique em **Transferir clientes**, escolha de quem saem e marque os clientes. Se marcar mais de uma pessoa em "Passar para", os clientes são divididos igualmente. Isso serve para quando um fera sai, ou quando um supervisor sai e o regional redistribui a carteira.
- **O motivo é obrigatório.**

**Transparência:** cada transferência fica registrada para sempre, com data, hora, de quem saiu, para quem foi, quem fez e o motivo. Ninguém consegue apagar esse registro.

**Quem vê cada transferência:**
- quem perdeu o cliente;
- quem recebeu o cliente;
- as pessoas acima deles na hierarquia.

Colegas da mesma loja e outras equipes não veem. Quem perdeu o cliente vê a transferência com o CPF mascarado, porque não tem mais acesso aos dados dele.

O responsável por um cliente só muda por transferência. Editar um contato não troca o fera, para que nenhuma mudança passe sem registro.

## Refins (refinanciamento)

A aba **Refins** aparece só para supervisores e níveis acima, e cada um vê os refins da própria equipe.

**Como um refin entra no sistema:**
- **Depois de um "Fechou":** quando alguém salva um contato com o resultado "Fechou", abre uma janela para marcar o refin. É opcional: dá para clicar em "Agora não". Os dados do cliente (CPF, nome e telefone) já vêm preenchidos. Isso vale também para feras, que marcam o refin mas não acessam a aba.
- **À mão:** na aba Refins, o botão **+ Marcar refin** serve para contratos fechados antes do sistema, ou que não foram marcados na hora.

O foco da Agenda é **CNC**: todo refin é registrado como CNC.

**Campos do refin:**
- **ADE do contrato:** opcional.
- **Data do contrato:** o dia em que o contrato foi fechado.
- **Refin pode ser feito a partir de:** obrigatório. Os atalhos de +4, +12, +18 e +24 meses contam a partir da data do contrato.
- **Primeira parcela paga em** e **Número de parcelas:** opcionais. Com os dois preenchidos, o sistema calcula quantas parcelas já foram pagas e quando o contrato termina.

**A lista segue o mesmo layout dos contatos:**

| Coluna | Mostra |
|---|---|
| Contrato feito | data do contrato |
| Parcelas pagas | por exemplo "15 de 84", com o fim previsto (no lugar da fase) |
| Tipo | CNC |
| Refin a partir de | a data, com o selo "Liberado" quando ela já chegou |

**Filtros:** contrato feito, refin a partir de (com o atalho "Liberados"), busca por CPF, nome ou ADE, e pessoa.

**Outros pontos:**
- Toda criação e alteração de refin fica no histórico. Só o Master exclui.
- Quando um cliente é transferido, os refins dele vão junto para o novo responsável.

## Fases do cliente

Cada contato com o mesmo CPF aumenta a fase:
- o 1º contato é a **Fase 1**, o 2º é a **Fase 2**, e assim por diante;
- a **Fase 5+** reúne o 5º contato em diante;
- depois de um contrato fechado, o próximo contato com o mesmo CPF recomeça na **Fase 1**.

**"Não atendeu" não avança a fase.**
- Um cliente na Fase 2 que não atende continua na Fase 2. A fase só sobe quando o cliente atende.
- Se o cliente ainda não tem fase, porque só houve tentativas sem resposta, o contato fica salvo com nome e telefone, mas o cliente aparece como **"Sem fase"** e **não entra na Agenda de retornos nem na previsão de contatos**. Isso evita poluir a agenda.
- Na aba Contatos, o filtro de fase tem a opção "Sem fase" para ver essas tentativas.

A fase é calculada sozinha, pela ordem das datas, e conta os contatos de toda a empresa com aquele CPF. Na ficha do cliente aparece o número exato, por exemplo "7º contato". Dá para filtrar por fase na Agenda, em Contatos e na aba Equipe.

## Filtros de data

Na aba Contatos há dois blocos de datas, e qualquer um pode ficar **em branco**:

- **Contato feito:** quando o contato aconteceu. Use sozinho para saber quantos contatos a pessoa fez num dia ou período.
- **Próximo contato:** quando o retorno está previsto. Use sozinho para saber quantos contatos a pessoa tem para fazer por dia. Cada cliente conta uma vez, pelo último contato registrado.

Embaixo dos filtros aparece a contagem por dia. Clicar num dia mostra só aquele dia.

## Segurança

- As senhas são guardadas criptografadas. Ninguém consegue lê-las, nem o Master nem quem tiver acesso ao banco.
- Depois de 5 senhas erradas seguidas, aquele e-mail fica bloqueado por 15 minutos.
- A pessoa precisa entrar de novo depois de 4 horas sem uso. Dá para mudar esse tempo no `config.php`.
- Toda criação, alteração e exclusão de contato fica no histórico, com quem fez e quando.
- Use sempre HTTPS na hospedagem. O `.htaccess` tem três linhas prontas para obrigar o HTTPS: é só apagar o `#` delas.

## Cópia de segurança (backup)

- **MySQL/MariaDB:** use o backup da hospedagem (cPanel › Backup) ou exporte o banco pelo phpMyAdmin com frequência.
- **SQLite:** copie o arquivo `dados/agenda.sqlite` com o sistema parado, ou fora do horário de uso.


## Bases de clientes ligadas (cadastro único, Base DNA na Agenda, conferência da ADE)

- **Cadastro único de clientes (carteira):** um registro por CPF com o nome e até 3 telefones. Todo nome e telefone novo digitado na **Agenda** (contato novo, edição ou "atualizar telefone"), nos **Refins**, nas **Oportunidades perdidas** e na **Reconquista** (pelo CPF da Base DNA) atualiza o cliente: o telefone mais recente fica em Telefone 1 e os anteriores descem, sem repetir. Ao digitar um CPF, o nome e o telefone vêm desse cadastro (sempre o mais recente). Na primeira vez que o site abre depois da atualização, ele preenche o cadastro com os nomes e telefones que já estavam na Agenda, nos Refins e nas Oportunidades (uma vez só). O Master continua baixando e importando a carteira na aba Contatos.
- **Base DNA na Agenda:** ao digitar o CPF num contato, aparece o quadro **"Base DNA: N propostas desse CPF"** (clique para ver as últimas: proposta, data, produto, valor, status e loja). Se o cliente não está em lugar nenhum do sistema, o nome vem da Base DNA.
- **Conferência da ADE nos Contratos fechados:** cada contrato mostra, embaixo da ADE: **DNA: Paga** (ou o status que estiver no DNA; passando o mouse aparecem produto, data e valor), **"no DNA: R$ …"** quando o valor do DNA é diferente do digitado, **"ADE não encontrada no DNA"** (a ADE não existe na Base DNA, que tem as propostas até a última extração) ou **"ADE de outro CPF no DNA"**. No resumo aparece quantas ADEs estão para conferir. Contratos mais novos que a última extração da Base DNA ficam sem selo até a próxima extração.
- **Valor do contrato no DNA (mesma conta da parcial):** a Base DNA guarda o **valor digitado** = valor líquido digitado + seguro digitado e o **valor aprovado** = valor líquido aprovado + valor seguro aprovado (as colunas do relatório completo de Propostas Digitadas, as mesmas da planilha Extracao_parcial). Na conferência, vale o aprovado quando a proposta já foi aprovada; senão, o digitado. As propostas que já estavam na base ficam com o valor antigo (só o líquido) até serem enviadas de novo: rode o ★ Base DNA ou envie os CSVs de novo para atualizar.
- **Valor do DNA vale nos Contratos fechados:** quando o valor de um contrato fechado é diferente do valor do DNA (mesma ADE e mesmo CPF), o contrato **passa a usar o valor do DNA** (aprovado; se ainda não aprovado, o digitado, os dois com seguro). Isso é feito a cada envio da Base DNA e também quando um "Fechou" é salvo e a ADE já está na base. O valor que foi informado no contato fica guardado: aparece embaixo do valor ("valor do DNA · informado R$ …") e no histórico de alterações do contato. Totais, Excel e relatórios passam a usar o valor do DNA. Se a ADE não for encontrada ou for de outro CPF, o valor informado continua.
- **Conferência também nos Refins:** a aba Refins mostra o mesmo selo do DNA embaixo da ADE (refin não tem valor, então confere só se a ADE existe, o status e o CPF).
- **Conferência na aba Base DNA:** depois de cada envio, a aba mostra quantos **Contratos fechados** e **Refins** da empresa conferem com o DNA, quantos têm ADE não encontrada, de outro CPF ou (nos contratos) valor diferente, e a lista dos que precisam ser conferidos (onde, ADE, cliente, data, fera, valor digitado e valor no DNA).
- **Reconquista com Refins e Oportunidades:** pelo CPF, a lista mostra as etiquetas **Refin** e **Oport. perdida**, e a ficha da adesão mostra o resumo (quantos refins, data do contrato e do refin; tipo, motivo e data da oportunidade). O Excel da Reconquista tem as colunas Refin e Oportunidade perdida.
- **Desempenho:** índice na ADE dos contatos (criado sozinho na atualização).


## Mudanças feitas em 09/10/2026 (outra conversa, juntadas aqui)

- **Parcial › Número Mágico:** na aba Extração › Número mágico, o botão **Enviar parcial para o time** publica um retrato da tela (lojas, coordenadoras e feras, com os números digitados à mão) na nova aba **Parcial › Número Mágico**, com aviso no sino. Mesma regra de visão do Desafio do dia: superintendente, coordenador e Master veem tudo; os demais, só a regional deles. Visão **Lojas** com a mesma identidade da aba Extração › Número mágico e da planilha ResumoNM: colunas Regional, Coordenadora/TIME, Quantidade super conta, Quantidade Novo + Inativo, Total R$ Superconta, Total R$ Novo + Inativo, TOTAL NÚMERO MÁGICO, Desafio (amarelo), Diária (azul), Atg % e Projeção $; coordenadoras e times **ranqueados pelo Atg %**, com a linha Total. Cores: bateu o desafio = azul cheio; zerado = vermelho cheio; projeção acima do desafio = letra azul; Atg % abaixo do Atg % da empresa (linha Total) = letra vermelha e a célula do Atg % vermelha. Visão **Feras**: ranking pela Projeção % NM, com Desafio em amarelo e Diária em azul.
- **Joy São Gonçalo:** as adesões da Reconquista em que o último consultor é **Débora, Douglas ou Camila** (só o primeiro nome, qualquer sobrenome) ou a **Thamires Aranha Mota** vão sempre para a Joy São Gonçalo.
- **Reconquista › "Gerou promessa":** pede o **número de protocolo** (no lugar da ADE).
- **Baldes para todos:** supervisor e feras também veem os Baldes, só da loja deles; o regional vê as lojas da regional; as lojas Joy veem os Baldes da franquia-mãe (Joy São Gonçalo = Niterói, Joy Barra do Piraí = Valença, Joy Campo Grande = Campo Grande Norte, Joy São Francisco = São Fidelis).
- **Número mágico › Feras:** Campo Grande (Vanessa, Eliane) volta a vir do portal (só Joy Campo Grande continua digitada à mão); a mesma fera em duas linhas do planejamento (uma com o nome completo e outra só com o apelido) vira uma linha só.

- **Reconquista › Inserir manual (09/10/2026):** botão **Inserir manual** para reconquistas feitas fora da base: CPF, data (hoje por padrão, pode mudar), nome, telefone (vêm preenchidos pelo cadastro de clientes quando o CPF já existe), **número de protocolo** (obrigatório, não pode repetir) e observação. Ao digitar o CPF, o site avisa:
  - se o CPF é de uma adesão da base (de qual loja e com quem está). Ao salvar, **a adesão passa para quem inseriu** (sai da lista do fera que estava com ela e conta para a loja de quem inseriu), com um contato "Gerou promessa" e o protocolo; o nome de quem estava com ela fica guardado;
  - se o CPF já teve outra inserção manual (data, protocolo e quem fez), para evitar duplicidade;
  - se o CPF está fora da base, fica registrado como reconquista fora da base.
  As inserções aparecem na seção **Inseridas manualmente** da Reconquista (fera vê as dele; supervisor e regional, as das lojas deles; superintendente e Master, todas), no Excel da Reconquista (aba própria) e no Relatório › Reconquista (coluna **Inseridas manualmente**). Quem inseriu (ou o Master) pode apagar; ao apagar, a adesão volta para quem estava com ela.
- **Número mágico:** a fera de Campos I que estava como "Brenda" no planejamento aparece como **Bruna** (correção do planejamento já enviado; as próximas planilhas já vêm com o nome certo).
- **Inserções manuais em "Viraram promessa":** as reconquistas inseridas manualmente entram na contagem de **Viraram promessa**, separadas: o quadro da Reconquista mostra o total e embaixo "N da base · N manuais"; no Relatório › Reconquista, o quadro mostra quantas foram inseridas manualmente e a coluna Viraram promessa mostra quantas são manuais em cada loja/fera. Uma inserção ligada a uma adesão que já está em Promessa/Efetivada no DNA não conta duas vezes. Contam sempre para a loja e a regional de quem inseriu.
- **Cliente de outra loja/regional:** se alguém insere manualmente um CPF que é de uma adesão de uma loja de outra regional, a adesão passa para quem inseriu (conta para a loja e a regional dele). O supervisor e o regional da loja de origem continuam vendo a adesão (com o responsável novo) e veem a inserção na seção Inseridas manualmente com a etiqueta **"cliente seu pego por outra loja"**, só para informação: ela não entra nos números deles no Relatório.

### Relatório › Reconquista separado por regional (09/10)

- A tabela (e a aba "Reconquista" do Excel) agora vem **separada por regional**: uma linha da regional com o somatório, depois as lojas dela (ranqueadas) e, em cada loja, os feras. No fim, a linha **Total**.
- A regional de cada loja é a cadastrada na aba Lojas. As lojas Joy satélite ficam na regional da própria loja Joy.
- Quem não tem loja (regional, superintendente) aparece em "Sem loja definida" **dentro da regional dele**. Lojas sem regional cadastrada ficam no grupo **Sem regional**, no fim.


### Número mágico › "Enviar parcial para o time" pergunta os dias úteis percorridos (09/10)

- Ao clicar em **Enviar parcial para o time** (Extração › Número mágico), a janela pergunta **quantos dias úteis foram percorridos**. Começa preenchido com os dias com produção no Acumulado CNC.
- Só aceita de **1 até os dias úteis do mês** (os do planejamento; em outubro/2026, 20). Fora disso, o botão de enviar fica bloqueado, e o servidor também recusa.
- A prévia, a Diária, a Projeção e o "N de 20 dias úteis" da Parcial › Número Mágico usam o número informado.

### Parcial › Número Mágico: Baixar Excel (09/10)

- Novo botão **Baixar Excel (.xlsx)** na aba Parcial › Número Mágico, só para **regional para cima** (regional, coordenador, superintendente e Master). Supervisores e feras não veem o botão.
- Mesma separação da Parcial MIX:
  - aba **Número Mágico**: coordenadoras e todos os times, com a linha Total;
  - aba **Regionais**: coordenadoras e um quadro de times por regional;
  - aba **Feras**: todas as feras num ranking só (visão empresa), pela Projeção % NM.
- Usa as mesmas cores e o mesmo ranking da tela: Atg % para lojas e coordenadoras, Projeção % NM para feras. O título leva a data e os dias úteis ("Dias úteis 10 de 20").
- O regional baixa só a regional dele (o nome do arquivo termina com a regional, ex.: `_RJ1`); quem vê tudo baixa todas.

### Relatório › Reconquista: Excel com aba Regionais e aba Trabalhados (09/10)

- O Excel do Relatório › Reconquista agora tem três abas, nesta ordem: **Reconquista** (a tabela por regional, loja e fera), **Regionais** e **Trabalhados** (a antiga aba "Contatos", com cada contato do período).
- Aba **Regionais**, no formato da Parcial MIX:
  - primeiro o ranking das regionais;
  - depois um quadro por regional com as lojas ranqueadas.
  - Colunas: Loja / fera, Adesões, Trabalhados (adesões com pelo menos um contato), %, Faltam e **Viraram promessa** (o mesmo número da tabela do Relatório no período, com as inseridas manualmente).
  - Ranking pelo %; empate desempata por Trabalhados.
- Cores: 100% trabalhado = azul-escuro com letra branca; nenhuma trabalhada = vermelho cheio; abaixo do % da empresa = letra vermelha; o resto em preto.


### Reconquista › Inserir manual: Master associa a uma loja (09/10)

- No **Inserir manual**, o Master vê o campo **Associar a uma loja**. Escolhendo uma loja, a reconquista feita fora da base passa a contar para essa loja (em "Viraram promessa" e no Relatório › Reconquista) e aparece para o supervisor e o regional dela. Sem escolher, fica com quem inseriu, como antes.
- Na lista **Inseridas manualmente**, o Master tem, em cada linha, um seletor de loja para trocar (ou tirar) a loja de uma reconquista já inserida.
- Só o Master: os outros níveis não veem o campo, e o servidor recusa se alguém tentar.

### Reconquista: base da Joy São Francisco e da Joy Barra do Piraí dividida (09/10)

- As duas bases compartilhadas agora são **divididas** em vez de aparecerem iguais nas duas lojas:
  - **São Fidelis 75% · Joy São Francisco 25%**
  - **Valença 60% · Joy Barra do Piraí 40%**
- A divisão é feita **por igual**: dentro de cada grupo (elegível e status no DNA), as adesões são distribuídas na ordem de faixa, produto e saldo, alternando entre as lojas. Assim os dois lados ficam com a mesma mistura de clientes, e não um lado só com os melhores.
- A adesão que já tem responsável fica no lado de quem pegou.
- A divisão fica gravada. Uma base nova não embaralha de novo: só as adesões novas são divididas, mantendo a proporção.
- Se um superior transferir uma adesão para alguém da outra loja do par, ela passa para o lado dessa loja.
- Cada lado vê só a sua parte: feras, supervisor e Relatório. No Relatório, cada adesão conta numa loja só.
- As porcentagens ficam em `RQ_SATELITES` no servidor.php (campo `parte` = fatia da Joy).

### Reconquista: meta do banco por loja (09/10)

- A meta da Reconquista passada pelo banco (por franquia) já vem cadastrada para **outubro/2026** (total 315).
  - Superintendente e Master podem trocar no botão **Metas do banco** da aba Reconquista: mês e meta por franquia.
- Cada franquia é ligada à loja do cadastro pelo código, ou pelo nome no caso do 56677 = "Rio de Janeiro - Campo Grande".
- Nas franquias com loja Joy, a meta é **dividida entre a franquia-mãe e a Joy na proporção dos clientes disponíveis** (elegíveis "Sem reconquista") de cada uma. A divisão usa maiores restos, para a soma bater com a meta do banco. As franquias são:
  - Niterói 56034 → Joy São Gonçalo;
  - Campo Grande Norte 56677 → Joy Campo Grande;
  - São Fidelis 56002 → Joy São Francisco;
  - Valença 55741 → Joy Barra do Piraí.
- Onde aparece:
  - na aba Reconquista: "Meta do banco (mês): N" no resumo, com a soma das lojas da visão;
  - no Relatório › Reconquista: colunas **Meta** e **% ATG** (viraram promessa no período ÷ meta) por regional, loja e Total;
  - no Excel: as mesmas colunas, nas abas Reconquista e Regionais.
- Para acompanhar o mês, use o período **Este mês** no Relatório.

### Reconquista: toda inserção manual conta em "Viraram promessa" (09/10)

- **Antes:** uma inserção manual ligada a uma adesão da base deixava de contar como manual em dois casos: quando a adesão já estava em Promessa/Efetivada no DNA, ou quando já tinha um "Gerou promessa". Nesses casos ela contava só pela base, e só se a adesão aparecesse no filtro da tela. Por exemplo, uma adesão **não elegível** não contava em lugar nenhum do quadro.
- **Agora:** **toda inserção manual conta como manual**, no quadro "Viraram promessa" e no Relatório › Reconquista. A adesão da base ligada a ela não conta de novo "da base", então nada conta duas vezes.
- **Loja associada pelo Master:** a inserção conta inteira para a loja associada (por exemplo, "Rio de Janeiro - Três Rios"):
  - Inseridas manualmente, Viraram promessa e Meta/% ATG;
  - o contato "Gerou promessa" criado pela inserção também conta nessa loja;
  - o supervisor e o regional da loja associada veem e contam a inserção, com o nome de quem inseriu;
  - a loja de quem inseriu vê a inserção só para informação, sem contar.

### Reconquista: promessas confirmadas contam mesmo sem contato (09/10)

- Lista de **promessas confirmadas**: adesões em **Promessa** no DNA que contam em "Viraram promessa" mesmo sem contato registrado na Agenda. Elas contam para a loja da adesão, que é a coluna N do DNA (`no_franquia`), com as regras das lojas Joy.
- A lista começa com as 12 adesões informadas em 09/10: 8828035, 9108710, 9292478, 10156532, 10296016, 9955210, 10459542, 10575747, 9106995, 9760293, 10222712, 10569344. O superintendente e o Master editam no botão **Promessas confirmadas** da aba Reconquista.
- Só as da lista entram. As outras adesões em Promessa no DNA continuam contando só se tiverem contato registrado.
- Como cada adesão conta:
  - se alguém registrou contato, conta para quem fez o último contato;
  - se a adesão tem inserção manual, conta como manual;
  - senão, conta na loja, na linha **"Promessas no DNA (sem contato)"** do Relatório.
- No Relatório, entram pela **data da promessa** (coluna I, `dt_promessa`) dentro do período.
- No quadro "Viraram promessa" (visão **Todos**), elas aparecem como "N só no DNA". Elegíveis e não elegíveis contam.

### Principal › Seguros (13/10) — aprovada e liberada para todos (13/10)

- Nova aba **Seguros** em Principal, para acompanhar os seguros vendidos. Cada seguro é inserido à mão com **Nome, CPF, ADE** e **data do seguro**.
  - A data começa em hoje. Para lançar os seguros que já foram feitos, é só colocar a data deles (hoje ou antes).
- **Hierarquia**, como nas outras abas: cada pessoa vê os seus seguros e os da equipe abaixo dela. Supervisor, regional e acima escolhem a fera que vendeu.
- **Validação:**
  - O seguro inserido por fera, supervisor ou regional entra como **Pendente**.
  - O inserido por superintendente ou Master já entra **Validado**.
  - O painel **Validação** (aba Seguros, botão ao lado de "Seguros") é só para **superintendente e Master** e lista todos os pendentes da visão.
  - No painel dá para validar ou recusar um a um, ou marcar vários e validar/recusar de uma vez. Recusar pede o motivo, que aparece para quem inseriu.
  - "Desfazer" volta o seguro para pendente.
  - O número de pendentes aparece na aba, para o superintendente e o Master.
- **Na lista:**
  - situação de cada seguro (Pendente, Validado, Recusado) e filtro por situação;
  - os pendentes aparecem sempre, qualquer que seja a data;
  - ranking por loja e por fera com **Validados** (recusados não contam) e **Pendentes**;
  - Excel com situação, quem validou e motivo, de regional para cima.
- **Validações:** CPF válido, ADE de 6 a 15 dígitos, e a mesma ADE não entra duas vezes.
- **Apagar:** quem inseriu ou um superior. Depois de validado, só superintendente ou Master.
- **Liberação:** aprovada em 13/10 e liberada para todos, seguindo a hierarquia (`SEGUROS_LIBERADO = true` no servidor.php e no index.html). Para voltar a deixar só o Master, troque para `false` nos dois.
- A tabela `seguros` é criada sozinha na primeira vez que o site abrir depois da atualização.
- **Painel FAM + MED** (primeira visão da aba Seguros):
  - **Origem:** o superintendente ou o Master clica em **Enviar planilha (.xlsx)** e escolhe a planilha Racional de metas. O sistema lê, na aba "Geral produtos":
    - os quadros tratados **FAM + MED** (colunas AM a AV, linhas 2 a 37): coordenadoras e times com Digitado/Formalizado MED e FAM, Soma, Meta, Projeção e Diária;
    - os **dados brutos** (colunas AL a AT, linhas 42 a 87): seguros por franquia e por fera, com produto (Bmg MED / Vida Familiar), Qtd Contrato e Qtd Seguro;
    - os dias úteis (E1 e G1).
  - **Na tela:** os quadros são **ranqueados aqui pela Projeção**, com as cores da regra clássica (meta batida azul; projeção > 100% letra azul; abaixo da projeção da empresa vermelho) e a linha Total.
    - Quem vê o quê:
    - superintendente, coordenador e Master: tudo, com filtro por regional;
    - regional: coordenação e times da regional dele;
    - lojas (fera, estagiário e supervisor): só o quadro dos times da regional.
    - Os dados brutos aparecem só para **superintendente e Master**, juntando MED e FAM por franquia e por fera, com a conversão (seguros ÷ contratos).
  - Só a versão atual fica guardada (tabela `parcial_seguros`).
- **Produto obrigatório:** cada seguro inserido precisa do produto, **Bmg MED** ou **Vida Familiar**. O produto aparece na lista, na validação e no Excel.
- **Seguros inseridos entram no Painel FAM + MED (atualizado em 13/10):**
  - Entram os **validados** e também os **ainda não validados** (pendentes). Os **recusados saem** do painel: para tirar um seguro, recuse-o no painel Validação; ele sai na hora e o motivo aparece para quem inseriu.
  - A planilha é a base. Os seguros com data **a partir do dia em que a planilha foi enviada** são somados ao painel, porque a planilha traz até o dia anterior. Assim nada conta duas vezes.
  - Cada seguro entra em Digitado e Formalizado do produto dele, no **time da loja da fera** e na coordenação da regional, e também no Total. A Projeção e a Diária são recalculadas com os dias úteis da planilha.
  - O time vem do código da franquia da loja (`SGP_TIMES` no servidor.php: 56842 = Riachuelo, 55736 = Campos I, 55737 = Campos II etc.). Nas lojas Joy, o time "Joy X" da planilha; a Joy São Francisco cai em "São Francisco".
  - No painel aparece quantos seguros aprovados foram somados. Para o superintendente e o Master também aparece se algum ficou sem time.
  - Quando uma planilha nova é enviada, a contagem recomeça a partir da data dela.
- **Banco de dados, mês a mês (13/10):**
  - Os seguros ficam guardados de forma permanente no banco MySQL do site, na tabela `seguros`. Lá ficam cliente, CPF, ADE, produto, fera, data, situação, quem validou ou recusou e o motivo. Saem só se alguém apagar.
  - Os painéis FAM + MED também ficam guardados **um por mês**, na tabela `parcial_seguros`. Enviar uma planilha nova substitui só a do mesmo mês; os meses anteriores continuam lá.
  - **Painel:** seletor **Mês do painel**, com os meses guardados. Cada mês mostra a planilha dele mais os seguros do app daquele mês (da data de envio até o fim do mês).
  - **Lista de seguros:** seletor **Mês** (últimos 12 meses) para ver e baixar o Excel de um mês inteiro.

### Principal: menu "Cadastro" (13/10)

- As abas **Equipe**, **Transferências** e **Usuários** ficam juntas num menu suspenso **Cadastro**, no fim da barra de abas do Principal.
- O menu mostra só as abas que a pessoa tem permissão de ver: o Master e o regional veem as três; o supervisor vê Equipe e Transferências.
- Quem só tem uma dessas abas (o fera, que vê só Transferências) continua com ela como aba normal.
- Com uma delas aberta, o botão mostra o nome dela (ex.: "Cadastro · Usuários").
- O menu fecha ao clicar fora ou com Esc. Os números de pendências das abas aparecem somados no botão.

### Contatos: "Quem fez o contato" (13/10)

- A coluna **Fera** da aba Contatos passou a se chamar **Quem fez o contato** e aparece para todos os níveis.
- O nome vem do servidor junto com cada contato. Por isso aparece mesmo quando a pessoa não está na lista de pessoas de quem está vendo; antes, nesses casos, aparecia "Outro usuário".
- Se o contato foi registrado por outra pessoa (ex.: o supervisor registrou para o fera), aparece embaixo "registrado por …".
- O mesmo nome vale para Contratos fechados, a ficha do cliente, a tela de editar contato e o "Copiar para o Excel".

### Nova marca: Joy 360 · Central de Gestão e Performance (13/10)

- O logo agora é **Joy 360**: o logo da Joy com "360" ao lado, em branco sobre fundo laranja (a mesma cor do logo), colado na imagem como se fosse uma extensão dela.
- O nome "Agenda de Negócios NÚMERO MÁGICO" foi trocado por **Central de Gestão e Performance** em todo lugar:
  - login, menu lateral e topo no celular;
  - título da aba do navegador;
  - propriedades dos arquivos Excel gerados.
- Se houver um arquivo oficial do logo Joy 360, ele substitui a imagem (constante `LOGO` no app.html).

### Parcial: regional também baixa o Excel; Relatório › Reconquista › Regionais ranqueada (13/10)

- **Baixar Excel (.xlsx)** de **Desafio do dia**, **Parcial CNC** e **Número Mágico** liberado para quem é **regional** ou acima.
  - O regional baixa só a regional dele; o nome do arquivo termina com o código (ex.: `_RJ1`).
  - Atualizar e Limpar continuam só para superintendente e Master.
- Excel do Relatório › Reconquista, aba **Regionais**:
  - nova coluna **Posição** (1º, 2º…) no ranking das regionais e em cada quadro de lojas;
  - ranking pelo **% ATG** (viraram promessa ÷ meta do banco); empate: viraram promessa e depois % trabalhado;
  - lojas sem meta ficam no fim.

### Setas na barra de abas (14/10)

- Em telas menores, quando as abas não cabem, aparecem **setas ‹ ›** nas pontas da barra (botões laranja). Clicar rola a barra para mostrar as abas escondidas.
- As setas somem quando não há mais nada para aquele lado. Em telas grandes, onde tudo cabe, elas não aparecem.
- A aba aberta sempre fica à vista, e a rolagem da barra se mantém quando a tela atualiza.
- Vale para Principal, Parcial e Extração.

## Reconquista: base no formato novo (15/10/2026)

- **Formato aceito.** "Enviar base" agora reconhece sozinha a planilha nova. As colunas são: CPF, fone1–3, email, dat_nascimento, UF, cidade, bairro, logradouro/número/complemento, Código Cliente, Link_Recon, Data Produção, CPF Consultor, Nome Consultor, Valor PMT, Valor Liberado e Saldo Devedor Atualizado. A planilha antiga (com Adesão e Status) continua funcionando.
- **Duplicados.** Fica um cliente por CPF: o CPF repetido na mesma planilha fica de fora. Em envios seguintes, o mesmo CPF atualiza o cliente que já está no sistema, sem criar outro, e mantém os contatos e o responsável. Se dois CPFs tiverem o mesmo Código Cliente, o segundo é guardado pelo CPF.
- **Loja.** A loja vem do Nome Consultor: o cadastro do consultor no sistema ou, se ele não estiver cadastrado, a loja em que ele aparecia na base anterior. Os clientes sem consultor, ou com consultor não identificado, ficam **livres para todas as lojas** até alguém assumir: o primeiro contato define o responsável. As divisões São Fidelis 75% / Joy São Francisco 25% e Valença 60% / Joy Barra do Piraí 40% continuam valendo.
- **Base anterior.** As adesões da base anterior que já tinham contato, "Gerou promessa", inserção manual ou promessa confirmada ficam guardadas. Elas continuam contando em "Viraram promessa", no Relatório e na Meta / % ATG, mas saem da lista de trabalho.
- **Status.** A base nova não traz o status do DNA. Por isso, as novas promessas passam a vir só de "Gerou promessa", das inserções manuais e da lista de "Promessas confirmadas".
- **Telas.** A lista e a ficha mostram cidade/UF, telefones, data de produção, PMT, valor liberado e saldo devedor. A ficha mostra também endereço, e-mail e nascimento. Essas colunas também entram no Excel da lista.
- **Só o CPF é obrigatório (15/10/2026).** A planilha não precisa ter co_adesao nem flag_elegibilidade.
  - Se tiver uma coluna de CPF, a base entra com o CPF como chave. Nomes aceitos: CPF, nu_cpf, cpf_cliente…
  - As outras colunas (Código Cliente, telefones, consultor, valores…) são opcionais e também são reconhecidas com nomes parecidos.
  - O cabeçalho pode vir depois de linhas de título.
  - Se a planilha antiga vier sem flag_elegibilidade, todas as adesões entram como elegíveis.
- **A base nova soma à anterior (15/10/2026).**
  - Quem estava na base anterior continua na lista para contato, com os contatos e o responsável. Nada é tirado da lista quando chega uma base nova.
  - O mesmo CPF não duplica.
  - Se uma versão anterior já tinha tirado os clientes da base antiga do DNA, eles voltam no próximo envio.
  - "Apagar última base" desfaz só o último envio e mantém o que já estava somado.

## Reconquista › Repetidos (16/10/2026)

- **Onde fica:** nova aba ao lado de "Meus retornos" e "Todos".
- **O que mostra:** o que virou promessa nos últimos 5, 7, 15, 20 ou 30 dias (ou um número de dias customizado) até a data da última base enviada e voltou nessa base, sem reconquista. Isso inclui "Gerou promessa", inserção manual e promessa confirmada do DNA.
  - A comparação é pela adesão e pelo CPF.
  - Cada cliente conta uma vez, pela promessa mais recente.
- **Na tela:**
  - Os totais: viraram promessa no período, repetidos e % repetidos.
  - A tabela por regional e loja.
  - A lista dos contratos repetidos, com data, cliente, adesão/protocolo, como virou promessa, quem fez e a loja.
- **A loja do contrato:** é a de quem fez a promessa. Na inserção manual associada pelo Master, é a loja associada. Na promessa confirmada sem contato, é a loja da adesão.
- **Excel:**
  - Aba "Mais repetidos" e aba "Menos repetidos": ranking das regionais e, em cada regional, as lojas ranqueadas. Lojas zeradas ficam de fora.
  - Aba "Contratos repetidos": a lista.
- **Quem vê:** só o superintendente e o Master. Para os outros cargos a aba não aparece, e o servidor não manda os dados da comparação.
- **Correções:**
  - Os feras não conseguiam registrar contato nos clientes da base nova (com loja pelo consultor, ou livres).
  - A inserção manual não achava pelo CPF o cliente da base nova.

## Coordenadora da Qualidade e Excel da Equipe (16/10/2026)

- **Novo cargo "Coordenadora da Qualidade"** (nível `qualidade`).
  - Quem cadastra: superintendente ou Master, na aba Usuários. O superior precisa ser superintendente ou Master.
  - **Reconquista:** visão integral, de todas as lojas, como o superintendente, incluindo "Repetidos". É só leitura: não registra contato, não insere manual, não transfere, não envia nem apaga base. O servidor bloqueia essas ações.
  - **Parcial:** todas as regionais em Parcial MIX, Desafio do dia, Parcial CNC, Número Mágico e Baldes. Os botões de baixar Excel da Parcial seguem a regra de "regional para cima".
  - **Não tem:** as outras abas do Principal (Agenda, Contatos, Equipe, Relatório, Seguros…), Transferências, Usuários e Extração. Ao entrar, abre direto na Reconquista.
- **Equipe › "Baixar Excel (.xlsx)"** (superintendente e Master).
  - Usa os números da tela, no período e na fase escolhidos.
  - Abas **Regional** (cada regional com a equipe abaixo dela), **Lojas** (supervisor e feras da loja, por regional) e **Feras** (cada fera e estagiário, com a loja e a regional).
  - Colunas: Contatos, Clientes, Fecharam, Conversão, Previstos hoje e Atrasados, com linha de Total.
- **Correção (16/10/2026): quem gerou promessa sai da lista de trabalho.**
  - Vale para a adesão com contato "Gerou promessa" e para a ligada a uma inserção manual.
  - Essas adesões não aparecem mais na lista nem em Atrasados, Para hoje, Próximos 7 dias e no número da aba. No Relatório, também saem de Previstos hoje e Atrasados.
  - Elas ficam em "Viraram promessa". No dia do contato, também aparecem em "Contatos feitos hoje".
- **Coordenadora da Qualidade: aba Relatório** com a visão completa, igual à do superintendente: Regional, Todas as lojas e Reconquista, de todas as regionais, e o Excel.
- **CPF nos Trabalhados (21/10/2026).**
  - No Excel do Relatório › Reconquista e no Excel da aba Reconquista, a aba **Trabalhados** traz o CPF do cliente de cada contato.
  - O CPF vem da adesão na base ou, se a adesão não tiver CPF, da inserção manual ligada a ela.
  - No Excel da aba Reconquista, a antiga aba "Contatos" passou a se chamar "Trabalhados" e também ganhou o nome do cliente.
- **Aba "Viraram promessa" nos Excel da Reconquista (22/10/2026).**
  - Lista todos os que viraram promessa: contato "Gerou promessa", Promessa/Efetivada no DNA com contato, promessa confirmada sem contato e inserções manuais.
  - Colunas: data, como virou, adesão, CPF, cliente, telefone, protocolo, quem fez, loja, regional e status no DNA.
  - No Excel do Relatório, a aba segue o período escolhido e bate com o total de "Viraram promessa" do relatório. No Excel da aba Reconquista, vêm todos que a pessoa enxerga.

## Calculadora › Contratos (25/10/2026)

- **Onde fica:** menu lateral **Calculadora** (abaixo de Principal) › aba **Contratos**. Substitui a planilha "Todas Lojas" do Google Sheets.
- **Quem vê:** enquanto `CALC_LIBERADO = false` (em `servidor.php` e no `index.html`), só o Master. Quando liberar, o coordenador de consignado, o superintendente e o Master veem e alteram tudo.
- **Lançar:** "+ Novo contrato".
  - Campos: data da digitação, loja (do cadastro, ou "Outra"), vendedor (sugere os feras da loja), origem, cliente, CPF, telefone, ADE, produto, banco, convênio, prazo, valor do contrato, valor calculadora, líquido, digitado por, status e observação.
  - "Salvar e inserir outro" mantém a loja, o vendedor, o digitador, a origem e a data.
  - O ADE não pode repetir. O sistema recusa observação com senha de cliente.
- **Importar / colar do Sheets:**
  - Aceita a planilha (lê a aba "Dados") ou as linhas copiadas do Sheets, nas mesmas colunas, com ou sem cabeçalho.
  - Mostra uma prévia: total, pagos, lojas não encontradas no cadastro e observações com senha (que ficam de fora).
  - O ADE já lançado não duplica.
  - Os números que o Sheets exporta em notação científica (CPF, telefone, ADE) são convertidos.
- **Status:** Digitado → Pago (com a data do pagamento) ou Cancelado.
  - Na lista: marque vários e use "Marcar como pago", "Voltar para digitado" ou "Cancelar". O botão "Pago" na linha marca com a data de hoje.
  - Qualquer campo pode ser editado a qualquer momento, e tudo fica no **Histórico** do contrato (quem e quando).
- **Mês:** o contrato conta no mês do pagamento (pago) ou da digitação (digitado ou cancelado). O seletor de mês guarda o histórico, sem copiar abas.
- **Parcial do mês:** soma só os pagos.
  - No topo: Pago total (valor do contrato), Pago a contar (calculadora), contratos pagos, ticket médio e digitados aguardando.
  - Na aba "Parcial do mês": por regional, por loja (com Portabilidade = PORT + REFIN PORT), por digitador, por banco, por convênio, por produto e por vendedor.
- **Excel:** aba "Parcial" (os mesmos quadros, com totais em fórmula) e aba "Contratos".

## Calculadora › Indicação e o cargo "Fera Consignado" (25/10/2026)

- **Novo cargo "Fera Consignado"** (nível `fera_consig`).
  - Fica abaixo do coordenador de consignado: o superior precisa ser coordenador, superintendente ou Master.
  - Pode ser cadastrado pelo coordenador de consignado, pelo superintendente ou pelo Master.
  - Por enquanto só tem a **Calculadora › Indicação**. Ao entrar, abre direto nela.
- **Aba Indicação** (dentro da Calculadora).
  - Supervisores, feras e estagiários **enviam clientes** ("+ Enviar cliente"). Os campos são provisórios (nome, CPF, telefone e observação) até a definição final. Um CPF que já está na fila não entra de novo.
  - O Fera Consignado (e o coordenador de consignado para cima) vê a **fila** e clica em **Pegar**. Só uma pessoa consegue pegar cada cliente, e quem tenta depois recebe "Outra pessoa já pegou".
  - Depois de pegar, marca **Concluída** ou **Sem sucesso**, ou **Devolve** para a fila. Quem enviou pode cancelar enquanto ninguém pegou.
- **Ao vivo:** com a aba aberta, a tela confere a cada **2 segundos** se mudou alguma coisa, com uma consulta leve. Só busca a lista quando mudou e avisa quando chega cliente novo na fila. Pausa quando a janela fica em segundo plano ou quando a pessoa sai da aba.
- **Quem vê:** enquanto `INDICACAO_LIBERADO = false` (em `servidor.php` e no `index.html`), só o Master, que envia e atende para testar.
- **Ao vivo: Parcial e Indicação (25/10/2026).**
  - Uma consulta levíssima (`aoVivo`: só o número da última parcial de cada tipo e a versão da fila de indicações) roda **a cada 2 segundos** com uma aba da Parcial (MIX, Desafio, CNC, Número Mágico, Baldes) ou a Indicação na tela.
  - Com a janela em **segundo plano** (ou em outra aba do site), a consulta roda **a cada 15 segundos**. Quando sai parcial nova ou chega indicação na fila, toca um som curto e aparece um **aviso no computador**. Clicar no aviso abre a aba.
  - Os avisos no computador precisam ser ativados uma vez em cada navegador: botão "Ativar avisos no computador", no sino ou na aba Indicação.
  - Os dados só são baixados quando alguma coisa mudou. A consulta não segura a sessão e, se o servidor ficar lento, espaça sozinha.
- **Documentos na Indicação (25/10/2026).**
  - No envio do cliente (e depois, pelo botão "📎 Documentos" da linha) dá para anexar **PDF, JPG, PNG ou WEBP, até 2 MB cada e até 10 por indicação**, com o tipo de cada um (RG/CNH, CPF, comprovante de residência, contracheque, extrato do INSS, extrato bancário, contrato, outro).
  - Foto grande é **reduzida no próprio navegador** antes de enviar (até 2000 px, em JPG): uma foto de celular de 12 MB vira cerca de 1,4 MB e continua legível. PDF acima de 2 MB é recusado com aviso.
  - O tipo do arquivo é conferido pelo conteúdo, não só pela extensão. Foto HEIC do iPhone recebe a orientação de enviar como JPG.
  - **Guardados para sempre**, na pasta `documentos` do site, com nome aleatório e sem extensão.
    - A pasta é bloqueada para acesso direto: o próprio sistema cria uma `.htaccess`, e há regra também na `.htaccess` da raiz.
    - No banco ficam os dados de cada arquivo: nome, tipo, tamanho, quem enviou e uma "impressão digital" (SHA-256) que impede o mesmo arquivo duas vezes na indicação.
  - **Só abre** quem enviou a indicação e quem atende (Fera Consignado, coordenador de consignado para cima, Master). O arquivo é entregue pelo sistema depois de conferir a permissão.
  - Fica **registrado** quem enviou, quem abriu e quem tirou cada documento.
  - "Tirar" (só coordenador de consignado para cima) tira o documento da indicação, mas o arquivo continua guardado no servidor.
  - **Backup:** a pasta `documentos` não está no banco de dados. No backup do site, inclua também os arquivos (o backup completo da Hostinger já inclui).
- **Calculadora › Documentos de clientes (25/10/2026).** Para o coordenador de consignado para cima (enquanto `INDICACAO_LIBERADO = false`, só o Master).
  - Pesquisa pelo **CPF** (inteiro ou pelo menos 3 números) ou pelo **nome** (pelo menos 3 letras). Mostra todas as indicações do cliente: quem enviou, a loja, o status, quem atendeu e **todos os documentos**, inclusive os que foram tirados da indicação (marcados).
  - **Alerta de fraude:** quando o **mesmo arquivo** (mesma impressão digital SHA-256) foi enviado na indicação de **outro cliente**, aparece "⚠ O mesmo arquivo foi enviado na indicação de outro cliente", com o nome e o CPF.
  - Cada documento tem Abrir, Baixar e **Quem abriu** (o registro de quem enviou, abriu ou tirou, com data e hora).
- **Reaproveitar documentos ao indicar o mesmo cliente de novo (25/10/2026).**
  - Ao digitar o CPF no "+ Enviar cliente", se o cliente já tem documentos guardados de indicações anteriores, aparece a lista **só com o tipo e a data** (por exemplo, "RG / CNH · enviado em 25/10/2026"), já marcada para reaproveitar. Quem indica **não vê o arquivo** nem o nome dele.
  - O documento reaproveitado entra na nova indicação apontando para o mesmo arquivo guardado. Na lista de documentos, quem indica vê "🔒 Guardado". Só o time da Calculadora (Fera Consignado, coordenador para cima, Master) abre.
  - **Contracheque, Extrato do INSS e Extrato bancário** não são reaproveitados: precisam ser enviados de novo a cada contrato. O novo entra junto e **o antigo continua guardado** na indicação anterior. Ninguém de quem indica apaga documentos.
  - Fica registrado quem reaproveitou cada documento (em "Quem abriu").

## Reconquista: base do BI do Banco BMG (26/10/2026, forma definitiva)

- **Formato.** O "Enviar base" reconhece sozinho a planilha do BI: nu_matricula, co_adesao, flag_elegibilidade, status_cliente_anterior, status_cliente_atual, flag_promessa_sem_retorno, gerentes, coordenador, supervisor, consultor, cashback, bancos, motivo impedido de operar, flag_atuacao, regra de pagamento e link_reconquista.
- **Cada envio sobrescreve a base.**
  - Quem não vier na base nova sai da lista de trabalho. Os contatos, as promessas e as inserções manuais continuam guardados e contando.
  - A base anterior **não fica guardada** (só o retrato da base atual, usado em "Repetidos"). Por isso "Apagar última base" não vale para a base do BI: para corrigir, envie de novo a base certa.
- **As fases não se perdem.**
  - Os contatos ficam presos à adesão (co_adesao). Se a adesão é nova, mas o cliente já estava no sistema com outro número (mesma matrícula ou mesmo CPF pela Base DNA), os **contatos, as inserções manuais e o responsável passam para a adesão nova**.
  - Uma adesão antiga que continua na base nova nunca perde as fases para outra (cliente com dois contratos).
- **Loja.** O BI não traz a franquia. A loja sai do **consultor** (cadastro de pessoas), senão do **supervisor**, senão da loja que a adesão já tinha, senão da franquia em que o consultor aparecia na base antiga. Sem nada disso, o cliente fica livre para todas as lojas. As divisões São Fidelis/Joy São Francisco e Valença/Joy Barra do Piraí continuam valendo.
- **FDR = deflator.**
  - O cliente com status atual FDR entra na **lista de trabalho**, com o selo vermelho "FDR · deflator": a loja e o consultor perdem dinheiro enquanto ele estiver assim.
  - O botão **"Só FDR · deflator"** liga e desliga a lista só com eles. Há também o filtro "Deflator (FDR)", com Todos / Só com FDR / Sem FDR.
  - FDR conta como cliente disponível na meta e no Relatório.
- **Na lista e na ficha:** situação (FDR / sem reconquista) e situação anterior, promessa sem retorno, banco de origem e cashback, atuação (prioridade), regra de pagamento e o aviso **"⚠ impedido"** quando o BI traz motivo de impedimento para operar. Tudo isso também sai no Excel da lista.
- **Fera Consignado (26/10/2026):** abre os documentos **só dos clientes que ele pegou**. Na fila, aparece "📎 N documentos · pegue para abrir". O coordenador de consignado para cima e o Master veem todos.
- **Correção (26/10/2026): "Erro no servidor" ao enviar a base do BI.**
  - A gravação ficou mais rápida: busca o CPF das adesões na Base DNA com poucas consultas em bloco (antes era uma por linha) e prepara os comandos uma vez só. Assim o banco fica menos tempo "travado" enquanto outras pessoas usam a Reconquista.
  - Se o banco estiver ocupado (deadlock ou espera de bloqueio), tenta de novo sozinho até 3 vezes.
  - Para o superintendente e o Master, a mensagem "Erro no servidor" agora traz o **detalhe técnico**, para mandar ao suporte.
- **Correção (26/10/2026): lojas sumindo na Reconquista com a base do BI.**
  - O BI não traz a franquia. Antes, a loja saía só de quem estava cadastrado no sistema (consultor ou supervisor), e o resto ficava "livre". Agora a loja de cada cliente segue esta ordem:
    1. o **consultor cadastrado** (inclusive nas lojas Joy);
    2. a **franquia da proposta na Base DNA** (a adesão é o número da proposta);
    3. a franquia que a adesão já tinha (base antiga do DNA);
    4. a franquia da mesma matrícula na Base DNA;
    5. o **supervisor** cadastrado;
    6. a franquia em que o consultor aparecia na base antiga;
    7. sem nada disso, livre para todas as lojas.
  - **Lojas Joy só pelo consultor:** o supervisor e a franquia nunca levam um cliente para uma loja Joy. Na base do BI acabou a divisão por porcentagem (São Fidelis 75/25 e Valença 60/40): o cliente fica com a franquia-mãe, a não ser que o consultor dele seja da Joy.
  - Depois do envio aparece um segundo aviso dizendo de onde saiu a loja de cada cliente (quantos pelo consultor, pela Base DNA, pela base anterior, pelo supervisor e quantos ficaram livres).
  - A lista mostrava "—" no nome da loja quando a loja vinha do consultor. Agora mostra o nome da loja do cadastro.
- **Equipe: "Previstos hoje Reconquista" e "Atrasados Reconquista" (26/10/2026).**
  - Duas colunas novas, ao lado de "Previstos hoje" e "Atrasados" da Agenda. Contam os retornos da Reconquista marcados para hoje e os vencidos.
  - Cada retorno conta para quem fez o último contato com o cliente e soma para os superiores (supervisor, regional…), igual às outras colunas.
  - Só entram os clientes ainda para trabalhar: sem reconquista ou FDR, na base atual e sem promessa.
  - As colunas também saem no Excel da Equipe (abas Regional, Lojas e Feras).

## Reconquista: envio automático da base do BI (26/10/2026)

- **Botão "Envio automático"** na Reconquista (superintendente e Master). Gera uma **chave** e baixa o **robô** já preenchido: `robo_reconquista.py` e `instalar_robo.bat`.
- **O robô** (Python + Playwright, de graça) roda no computador onde a pessoa entra no BI, pelo **Agendador de Tarefas do Windows**, no horário escolhido (segunda a sexta, ou todos os dias). A cada execução ele:
  1. abre o relatório da Reconquista no BI do BMG (no Microsoft Edge, com o login guardado);
  2. clica em "Mais opções" › "Exportar dados" no quadro da tabela;
  3. manda a planilha para o Joy 360, que **substitui a base** igual ao "Enviar base", sem perder as fases.
- **Instalação (uma vez):**
  1. Instalar o Python (python.org, marcando "Add python.exe to PATH").
  2. Deixar os dois arquivos baixados na mesma pasta e dar dois cliques no `instalar_robo.bat`. Ele instala o Playwright, cria a tarefa "Joy360 Reconquista" no Agendador e abre o navegador para **entrar no BI uma vez** (marcar "Continuar conectado").
- **Registro:** fica em `%USERPROFILE%\Joy360-robo\robo.log`. Se der erro, o robô guarda uma imagem da tela em `erro.png`. Na tela do "Envio automático" aparecem os últimos envios.
- **Do lado do servidor:** `POST servidor.php` com `envio=reconquista`, `chave` e o arquivo `arquivo` (.xlsx ou .csv). O servidor lê a planilha sozinho (precisa da extensão **zip** do PHP, que vem ativa na Hostinger).
  - A chave fica guardada só como "impressão digital" (SHA-256).
  - Gerar uma chave nova invalida a antiga. "Desligar" apaga a chave.
- Se o BI pedir login de novo, o robô registra no log: basta rodar `python robo_reconquista.py --configurar`. Se o BMG mudar o relatório, o campo "Título do quadro" escolhe qual quadro exportar.
- **FDR em destaque (26/10/2026).**
  - **Relatório › Reconquista:** botão **"Só FDR · deflator (N)"**, que liga e desliga. Ligado, o relatório inteiro mostra só os clientes em FDR (contatos, promessas, a fazer, retornos), sem meta. O **Excel baixado** sai do mesmo jeito: título "SÓ FDR" e arquivo `Relatorio_Reconquista_SO_FDR_…`.
  - Nova coluna **FDR** (quantos clientes em FDR) em cada regional e loja, na tela, na aba "Reconquista" (última coluna) e na aba "Regionais" do Excel.
  - Nova aba **"FDR"** nos dois Excel (Relatório e aba Reconquista): todos os clientes em FDR com loja, consultor, supervisor, contatos, fase, último resultado, próximo contato (vermelho se vencido), responsável, banco, cashback, atuação, impedimento e link.
  - Na Principal › Reconquista, o botão "Só FDR" filtra a lista, e o "Baixar Excel" sai com o filtro.
  - Os clientes com **"promessa sem retorno"** (o BI marca quem já prometeu e não pagou) continuam na lista, com o selo amarelo "Promessa sem retorno".
- **Correção (26/10/2026): clientes de Paracambi na Joy Campo Grande.**
  - Quando o consultor é da **Joy Campo Grande** e o contrato é de **Paracambi** (pela Base DNA ou pela base anterior), o cliente **fica em Paracambi**.
  - É a única exceção: nas demais situações a loja Joy continua sendo atribuída pelo consultor, como antes.
  - O aviso depois do envio mostra quantos clientes caíram nesse caso.
  - **Envie a base do BI de novo** depois de subir a atualização. As fases não se perdem.
- **Correção (26/10/2026): Relatório da Reconquista batendo com o BI (2427).**
  - Os clientes com situação anterior **"FDR E PROMESSA"** no BI (já prometeram e não pagaram) **saem da lista de trabalho**, do Relatório, da meta e dos previstos/atrasados, como no BI.
  - Eles continuam guardados e contam em "Viraram promessa" se virarem promessa.
- **Reconquista (26/10/2026): clientes de "Baixa prioridade" fora da lista.**
  - Os clientes com atuação **"BAIXA PRIORIDADE"** na base do BI (coluna flag_atuacao) não aparecem mais na lista de trabalho, no Relatório, na meta, nos previstos/atrasados nem nas listas de FDR.
  - Os dados deles continuam guardados. Se algum virar promessa (contato, inserção manual ou promessa confirmada), conta normalmente em "Viraram promessa".
  - O topo da aba Reconquista mostra quantos ficaram fora por baixa prioridade.
  - **Exceção:** clientes em **FDR** continuam na lista mesmo com baixa prioridade (a loja e o consultor perdem dinheiro enquanto estão em FDR).
- **Canal "Mola" agora se chama "Help Liga!" (26/10/2026).** O nome mudou em todo o site: na escolha do canal do contato, nos quadros e tabelas do Relatório, na lista de contatos, nos avisos e nas colunas de canal dos Excel e do "Copiar para o Excel". Os contatos antigos marcados como Mola aparecem como Help Liga! (é o mesmo canal; nada se perde).
- **Novo contato com 3 telefones (26/10/2026).**
  - O formulário de contato agora tem **Telefone do cliente 1** (obrigatório), **Telefone do cliente 2** e **Telefone do cliente 3** (opcionais; se preenchidos, com DDD).
  - Ao digitar o CPF de um cliente já cadastrado, os três telefones do cadastro do cliente são preenchidos na ordem (sem apagar o que já foi digitado). O mesmo vale ao registrar um novo contato pela ficha.
  - Ao salvar, o cadastro único do cliente fica com os telefones na ordem informada (1, 2, 3); os antigos que não foram repetidos descem.
  - A ficha do cliente mostra todos os telefones no topo.
  - O banco ganha as colunas telefone2 e telefone3 em acionamentos (criadas sozinhas na primeira vez que o site abre).
- **Coordenadora da Qualidade: Parcial MIX e Seguros com todas as regionais (26/10/2026).**
  - **Parcial MIX:** vê todas as regionais (com o filtro de regional) e pode **baixar o Excel**. Não publica nem limpa a parcial.
  - **Principal › Seguros:** a aba aparece para ela, com os seguros de todas as regionais (lista, ranking por loja e por fera, Excel) e o **Painel FAM + MED** de todas as regionais. É só para ver: não insere, não valida, não apaga e não envia planilha (o servidor também bloqueia).
- **Campanhas (26/10/2026):** nova seção no menu lateral, entre **Parcial** e **Extração** (ícone de megafone), visível para todos. Por enquanto mostra "Nenhuma campanha publicada ainda"; o conteúdo vai ser definido.

### Campanhas (26/10/2026)

- **Onde:** seção **Campanhas** no menu lateral, entre Parcial e Extração. Todos veem.
- **Quem cuida:** a **Coordenadora da Qualidade** (e o superintendente e o Master). Ela vê o botão **+ Nova campanha** e, em cada campanha, **Editar** e **Excluir**. Os demais só leem (o servidor também bloqueia).
- **Campos da campanha:** título, imagem do cartão, resumo (aparece no cartão), texto explicativo (com **negrito** e listas), data de início e de fim, para quem vale (todas as lojas ou uma regional), anexo em PDF (opcional) e "Fixar no topo".
- **Imagem recomendada: 1600 × 800 px** (proporção 2:1, horizontal, como um banner), JPG ou PNG, até 2 MB. O sistema reduz sozinho imagens maiores. Ao escolher a imagem, aparece o tamanho dela e um aviso se a proporção não for 2:1 (o cartão corta as bordas) ou se ela for pequena demais. Deixe textos e logos longe das bordas.
- **Datas:** a campanha entra no ar sozinha na data de início e vai para "Encerradas" depois da data de fim. As **agendadas** só quem cuida das campanhas vê até começarem.
- **Li e entendi:** cada pessoa abre a campanha e marca "Li e entendi". Quem cuida vê, em cada cartão, "X de Y leram" e, dentro da campanha, a tabela por loja com quem ainda não leu. Contam as pessoas ativas das lojas (fera, estagiário, supervisor) e os regionais; na campanha de uma regional, só os dessa regional. Ao editar, dá para marcar **"Pedir Li e entendi de novo"** quando algo importante mudar.
- **Avisos:** a seção mostra quantas campanhas faltam ler, o sininho mostra "N campanhas novas para ler" e, com o site aberto (ou com os avisos no computador ativados), chega o aviso "Nova campanha".
- **Arquivos:** a imagem e o PDF ficam na pasta `documentos/campanhas` do servidor (fechada para o navegador); só abrem pelo próprio site, para quem pode ver a campanha. Excluir tira a campanha do ar para todos (ela fica guardada no banco, com quem excluiu).
- **Banco:** tabelas novas `campanhas` e `campanhas_lidas`, criadas sozinhas na primeira vez que o site abre.

### Calculadora › Contratos: histórico dos meses pela planilha (26/10/2026)

- No **Importar / colar do Sheets**, ao escolher o **.xlsx** baixado do Google Sheets, o sistema lê, além da aba "Dados", **da 3ª aba até a última**: uma aba por mês (o nome da aba precisa ter o mês e o ano, ex.: "Janeiro 2026", "SETEMBRO 2026").
- Essas abas só têm o **resumo do mês**, não contrato por contrato. De cada uma o sistema guarda: o quadro **por loja** (regional, pago total, pago a contar e portabilidade), **por regional**, **por digitador**, **por banco** e **por convênio** (calculadora, quantidade e ticket médio) e os **consultores ativos**. Quando a coluna da regional vem vazia (ex.: janeiro), usa a regional da mesma loja nas outras abas.
- Antes de importar aparece a lista dos meses encontrados com os totais, e as abas ignoradas (sem mês no nome, sem o quadro "Nome Loja · PAGO TOTAL", ou do mês atual, que vem dos contratos lançados). A caixa "Importar também o histórico" vem marcada; importar de novo **substitui** o resumo daquele mês.
- Os meses importados aparecem no seletor **Mês**. Num mês só com histórico, a tela mostra os totais e as tabelas da planilha. Num mês que tem contratos lançados e também histórico, aparece a opção **Resumo da planilha** ao lado de "Parcial do mês".
- Banco: tabela nova `calc_meses`, criada sozinha.
- **Calculadora liberada para o superintendente (26/10/2026).** Enquanto a Calculadora não é liberada para todos, além do Master o **superintendente** também vê e usa a seção inteira: **Contratos** (lançar, editar, importar, marcar pago, histórico dos meses), **Indicação** (a fila, como quem atende) e **Documentos de clientes**. Os demais cargos continuam sem ver até a liberação.
- **Seguros: inserção e validação desativadas (27/10/2026).** Saíram o botão **+ Inserir seguro** e a aba **Validação** (o servidor também recusa). A aba Seguros fica com o **Painel FAM + MED** (da planilha) e a lista **Seguros inseridos (histórico)**, só para consulta. O painel passa a mostrar só os números da planilha (os seguros inseridos no app não são mais somados).

### Seguros pelo BI, metas no Joy 360 e aba em Parcial (27/10/2026)

- **A aba Seguros mudou de lugar:** saiu de Principal e agora fica em **Parcial**, logo depois da Parcial MIX.
- **Painel FAM + MED pelo BI:** o botão **Enviar exportação do BI** recebe a exportação do **Extrator Produção Seguros** com, em Dimensões, **Franquia, Consultor e Produto Seguro** e, em Métricas, **Qtd Seguro Digitado** e **Qtd Seguro Aprovado** (produtos BMG MED e VIDA FAMILIAR). Digitado = Qtd Seguro Digitado; Formalizado = Qtd Seguro Aprovado. O painel fica igual ao da planilha (coordenadoras, times, dados brutos por franquia e por fera, cores e ranking).
- **Lojas Joy:** no BI as vendas da Joy vêm dentro da franquia-mãe. O sistema separa pelo **consultor** (lista fixa das Joy e cadastro): consultor da Joy Campo Grande na franquia Campo Grande vai para o time Joy Campo Grande, e assim por diante.
- **Metas de seguros** (botão na aba): meta de cada time no mês, a regional de cada time, a franquia do BI de cada time (ou a loja Joy), a coordenadora de cada regional, os **feriados** e os **dias úteis** (em branco = segunda a sexta menos os feriados). Na primeira vez, os times e as metas vêm da última planilha Racional de metas; num mês novo, vêm do mês anterior (é só conferir e salvar). Salvar as metas recalcula na hora o painel do mês.
- **Dias percorridos:** o BI traz até a última atualização, então o painel conta os dias úteis até ontem.
- Se uma franquia do BI não tiver time nas metas, o painel avisa ("Franquias do BI fora do painel") com o atalho para as metas.
- **Robô dos seguros (na aba Seguros):** botão **Envio automático (robô)**, só para superintendente e Master. Tem **chave e tarefa próprias** ("Joy360 Seguros"), separadas do robô da Reconquista (gerar uma chave não derruba a outra) e um login do BI próprio. Escolha o link do Extrator Produção Seguros, a frequência (uma vez por dia, de hora em hora ou a cada 2 horas, do horário de começo até o horário final) e os dias. Baixa `robo_seguros.py` e `instalar_robo_seguros.bat`; o registro fica em `Joy360-robo\robo_seguros.log`. Deixe o Extrator com Franquia, Consultor e Produto Seguro marcados em Dimensões (o BI guarda a última escolha).
- O botão **Planilha Racional** continua funcionando (jeito antigo), se precisar.
- Leitura de .xlsx no servidor: passa a aceitar arquivos cujas tags vêm com prefixo (como os do Extrator de Seguros).
- **Robôs "só quando eu clicar" (27/10/2026).** No robô dos **Seguros** (Frequência) e no da **Reconquista** (Dias) há a opção **"Só quando eu clicar (envia uma vez)"**: nada fica agendado no Windows (e, se havia tarefa agendada, ela é apagada). O instalador cria na Área de Trabalho o atalho **Enviar seguros ao Joy 360** (ou **Enviar Reconquista ao Joy 360**): dois cliques, o navegador abre, exporta o BI, envia uma vez e mostra o resultado (aperte Enter para fechar; se der erro, a janela fica aberta com a mensagem). Nos Seguros, essa é a opção que vem marcada.
- **Robôs: escolha do navegador (27/10/2026).** Nos dois robôs (Seguros e Reconquista) há o campo **Navegador deste computador**: **Microsoft Edge** ou **Google Chrome**. Cada pessoa baixa o robô no próprio computador, com o navegador que usa para entrar no BI. A chave do robô é de cada login: duas pessoas com logins diferentes têm chaves diferentes e uma não derruba a outra (gerar de novo com o mesmo login troca a chave desse login).

### Acompanhamento de propostas: a Parcial CNC não depende mais da Data Status do DNA (27/10/2026)

- **O problema:** o DNA nem sempre marca o dia certo do pagamento. Ex.: proposta 10682078, digitada em 23/10 e paga em 26/10, apareceu no extrator com 27/10. Como a aprovação do dia usava a Data Status, ela ficou fora do fechamento de Paracambi no dia 26.
- **Como funciona agora:** o Joy 360 guarda cada proposta (Crédito na Conta) que aparece nas extrações e anota **ele mesmo o dia em que viu a proposta paga pela primeira vez**:
  - se a proposta já tinha sido vista **não paga**, vale o dia em que o Joy 360 a viu **paga** (ou a data do DNA, quando ela cai entre a última vez que estava não paga e esse dia);
  - se ela já apareceu paga na primeira vez, vale a data do DNA (como antes);
  - depois de paga, continua paga, mesmo que o status mude depois no DNA.
- **Na aprovação do dia** (Digitadas do dia, prévia e **Enviar parcial para o time** da Parcial CNC): a proposta digitada em outro dia conta no dia do pagamento do acompanhamento. As pagas no dia que **não vieram** nas extrações do DNA entram mesmo assim. Um aviso azul mostra quantas entraram ou tiveram o dia corrigido.
- **O que alimenta:** toda extração de Digitadas do dia (★ Enviar Digitadas, ★ Enviar Digitadas dia anterior, ★ Envio automático, Buscar no DNA agora, Enviar extração .csv) e de Propostas Pagas do mês (Acumulado CNC). Os favoritos e o robô agora trazem também as **propostas digitadas nos últimos 30 dias com o status de agora** (é o que permite ver a proposta antiga mudar para Paga). **Gere os favoritos de novo** (★ Enviar Digitadas, ★ Enviar Digitadas dia anterior e ★ Envio automático) para eles trazerem esse terceiro relatório.
- **Precisão:** o dia é o da extração em que a proposta apareceu paga. Com o **★ Envio automático** ligado durante o dia, o dia fica certo; se só houver extração na manhã seguinte, a proposta paga à tarde pode cair no dia seguinte (aí dá para corrigir à mão).
- **Tela "Acompanhamento de propostas"** (Extração › Digitadas do dia): **Pagas** dos últimos 15 dias, com o dia do Joy 360, a origem (Joy 360, DNA ou Corrigido) e a data do DNA em vermelho quando é diferente; e **Em andamento** (não pagas dos últimos 30 dias, com quantos dias estão paradas). O superintendente e o Master podem **corrigir o dia do pagamento** ou marcar como não paga; a Parcial passa a usar o dia corrigido.
- Banco: tabela nova `dna_esteira` (criada sozinha; guarda até 150 dias, sem dados do cliente).

### Seguros › Produção do dia (27/10/2026)

- Nova aba **Produção do dia** em Parcial › Seguros (ao lado do Painel FAM + MED).
- **Como enviar** (superintendente e Master): no BI, no Extrator Produção Seguros, deixe Franquia, Consultor e Produto Seguro em Dimensões, Qtd Seguro Digitado e Qtd Seguro Aprovado em Métricas, BMG MED e VIDA FAMILIAR em Produto e, em **Data Digitação, só o dia**. Exporte e use **Enviar produção do dia (BI)**. O dia vem do próprio arquivo (o BI escreve "dt_adesao é 27/10/2026" nos filtros); se não vier, vale o campo Dia.
- Se alguém mandar a exportação de um dia pelo botão do **Painel FAM + MED** (ou o robô dos seguros exportar com o filtro de um dia), ela vai sozinha para a Produção do dia e **não mexe no painel do mês**.
- **O que mostra:** coordenadoras e times (lojas Joy separadas pelo consultor, como no painel) com Digitado e Aprovado de MED e FAM, **Soma** (aprovado MED + FAM), **Diária** (a do time no Painel FAM + MED do mês) e **% Diária** = Soma ÷ Diária, ranqueados. Azul = bateu a diária (ou a meta do mês já está batida); vermelho = nenhum aprovado no dia. Superintendente e Master veem também a tabela **Por fera**.
- **Dias anteriores:** cada dia fica guardado (até 120 dias) e dá para escolher no campo Dia. Mandar o mesmo dia de novo substitui.
- Visão: igual ao painel (todas as regionais para quem vê tudo; a própria regional para os demais; o quadro das coordenadoras de regional para cima).
- Banco: tabela nova `sgp_dia` (criada sozinha).
- **Produção do dia: o mês inteiro numa exportação só (27/10/2026).** Com **Data Digitação** marcada em Dimensões (junto com Franquia, Consultor e Produto Seguro), a exportação traz o mês dia a dia. Ao enviar (pelo botão da Produção do dia, pelo do Painel FAM + MED ou pelo robô), o sistema:
  - monta a **Produção de cada dia** do mês, com a **diária daquele dia** = (meta do time − aprovados do time antes do dia) ÷ dias úteis que faltavam contando o dia;
  - e, se for do mês atual, atualiza também o **Painel FAM + MED** (a soma de todos os dias).
  Conferido com a exportação de 27/10: 18 dias, 242 digitados e 142 aprovados, iguais ao total do BI. Mandar de novo substitui os dias que vierem no arquivo.

### Reconquista: checar promessas na carteira do BI (27/10/2026)

- Botão **Checar promessas (BI)** na aba Reconquista (superintendente e Master). Recebe a exportação do BI com **todos os contratos da empresa** (nu_matricula, co_adesao, anomes_referencia, status_cliente_anterior, **status_cliente_atual** (coluna G), dt_promessa, dt_retorno…).
- No **mês mais recente** do arquivo, as adesões com status atual **FDR E PROMESSA**, **PROMESSA** ou **RECONQUISTA** são a prova real de que o cliente prometeu: saem da lista de trabalho (e do "Só FDR") e passam a contar em **Viraram promessa**, com a data da promessa do BI. Na lista de Viraram promessa e nos Excel aparecem como **"FDR virou promessa (BI)"**, **"Promessa no BI"** ou **"Reconquista no BI"**.
- Cada envio substitui a checagem anterior. O topo da aba mostra quando foi a última checagem e quantas adesões estão em promessa.
- O arquivo é grande (cerca de 100 mil linhas, 7 MB): o servidor lê em fluxo, sem carregar tudo na memória (cerca de 7 segundos). Conferido com a carteira de 27/10: 108.551 linhas; no mês 10/2026, 217 em promessa (28 FDR e promessa, 90 promessa, 99 reconquista); da lista de agora, 9 FDR e 12 sem reconquista viraram promessa.
- Se aparecer "Arquivo maior do que o servidor aceita", aumente o limite de upload do PHP no hPanel (PHP › Configuração › upload_max_filesize e post_max_size, por exemplo 64M).

### Seguros: baixar em Excel e diária mínima de 1 (28/10/2026)

- Botão **Baixar Excel** no **Painel FAM + MED** e na **Produção do dia**. O arquivo traz o que está na tela, com as mesmas cores e o mesmo ranking. Na visão geral (todas as regionais) vem também a aba **Regionais**, com um quadro por regional, e na Produção do dia, para superintendente e Master, a aba **Por fera**. Se uma regional estiver escolhida no filtro, o Excel sai só dela.
- **Produção do dia: diária mínima de 1 seguro.** Time com diária abaixo de 1 (inclusive 0, quando a meta do mês já foi batida) passa a ter diária **1**. A diária da regional e a do total são a soma dos times, então também ficam com no mínimo 1. Vale para os dias já enviados, sem precisar reenviar. O Painel FAM + MED (meta e diária do mês) não muda.

### Reconquista: checagem do BI valida as inserções manuais (28/10/2026)

- Se a checagem de promessas do BI confirma um cliente que já foi **inserido manualmente**, ele **não conta de novo**: a checagem serve só como validação. Vale pela adesão ligada à inserção e também pelo **CPF** (outra adesão do mesmo cliente, ou inserção feita quando o cliente ainda não estava na base).
- Em "Viraram promessa", no relatório e nos Excel, esse cliente continua contando uma vez só, como **"Inserida manualmente (validada no BI)"**. No quadro "Inseridas manualmente" aparece o selo **validada no BI** (e o total de validadas no título); o Excel da Reconquista ganhou a coluna **Validada no BI**.
- O aviso ao enviar a checagem mostra quantas inserções manuais foram validadas, e elas não entram na conta de "FDR / sem reconquista que viraram promessa".

### Calculadora › Contratos: meses (28/10/2026)

- A Calculadora foi **liberada para o coordenador de consignado** (além do superintendente e do Master), que passa a cuidar dos meses sozinho, sem precisar mexer no sistema.
- Botão **Meses** na aba Contratos:
  - **Iniciar o próximo mês** (dá para iniciar a partir do mês anterior a ele). O mês novo começa com as listas do formulário e as regionais do mês anterior; a **meta** é informada a cada mês. Na mesma hora dá para **fechar o mês anterior** (opcional).
  - **Configurar** um mês aberto: meta do mês (pago a contar), listas do formulário de contrato (digitado por, bancos, produtos, convênios, origem e prazos, um por linha) e regional das lojas que não estão cadastradas no sistema (`LOJA = REGIONAL`). As listas e regionais deixaram de ficar fixas no código.
  - **Fechar** o mês depois de conferir: os contratos dele ficam travados, ou seja, não dá para lançar, editar, excluir nem marcar como pago dentro dele, e a importação do Sheets pula esse mês. Um contrato **digitado** de mês fechado ainda pode ser marcado como pago com data de um mês aberto (e passa para ele).
  - **Reabrir** um mês fechado para corrigir, com **motivo obrigatório**. Depois de corrigir, feche de novo.
  - **Registro**: quem iniciou, configurou, fechou e reabriu cada mês, quando e por quê. As alterações de cada contrato continuam no histórico do contrato.
- Mês sem registro conta como aberto e usa as listas e regionais do último mês configurado antes dele. Com meta cadastrada, a parcial do mês mostra o quanto da meta foi atingido e quanto falta.
- O servidor confere todas essas travas (não depende só da tela). O banco ganha as tabelas `calc_periodos` e `calc_periodos_log` (criadas sozinhas na primeira vez que o site abre).

### Parcial › Calculadora (28/10/2026)

- O objetivo da Calculadora é **parar de usar o Google Sheets**: toda a digitação dos contratos passa a ser feita no Joy 360 (aba Calculadora › Contratos), pelo coordenador de consignado. A aba Contratos continua restrita (coordenador de consignado, superintendente e Master), por causa dos dados dos clientes e da checagem de documentos.
- Nova aba **Parcial › Calculadora** para todos, só com números, sem nome de cliente, CPF ou documento:
  - **Quem vê tudo** (superintendente, Master, coordenador de consignado, coordenadora da qualidade e Fera Consignado): a empresa inteira, com o ranking por regional, por loja, por vendedor e por produto. Se o mês tiver meta, ela aparece com o quanto falta.
  - **Regional**: só a regional dele, com o ranking das lojas da regional, os vendedores e os produtos da regional.
  - **Supervisor, fera e estagiário**: o ranking das lojas da regional (com a própria loja destacada), a posição da loja entre todas as lojas da empresa e o detalhe só da própria loja (vendedores e produtos).
- Números: pago a contar (valor da calculadora), contratos pagos, ticket médio, pago total, portabilidade e digitados aguardando. Conta o que foi pago no mês, pela data do pagamento. Dá para escolher o mês.
- Atualiza sozinha na tela quando o coordenador lança ou paga um contrato, sem aviso no sino.
- A divisão por loja e regional é feita no servidor: cada pessoa só recebe os números que pode ver.
- **Lista de contratos** (28/10/2026): na Parcial › Calculadora, a visão **Contratos** mostra os contratos do mês dentro do que cada um pode ver (a loja, a regional ou a empresa). Aparecem o dia da digitação, o dia do pagamento, o status, a loja, o vendedor, o cliente, o CPF, o ADE, o produto, o banco, o convênio, o prazo, o valor do contrato e o valor da calculadora. Tem busca, filtros por status, loja e vendedor, e o botão Baixar Excel. **Não aparecem** documentos, telefone nem observação. Os cancelados aparecem na lista, mas não somam.
- **Envio da parcial** (28/10/2026): a Parcial › Calculadora não mostra mais os contratos ao vivo. Ela mostra a **última parcial enviada** pelo coordenador:
  - Em Calculadora › Contratos, o botão **Enviar para a Parcial** manda os contratos do mês escolhido para a Parcial. Cada envio é uma foto: o que for lançado ou alterado depois só aparece no próximo envio. Um aviso em Contratos mostra quando foi o último envio, por quem, e se há contratos alterados depois dele.
  - **Remover última parcial** tira da Parcial o último envio daquele mês e volta para o envio anterior (se não houver, o mês sai da Parcial). Os contratos não mudam.
  - Quando chega um envio novo, a tela da Parcial se atualiza sozinha e quem não estiver nela recebe um aviso. Ficam guardados os 30 últimos envios de cada mês (tabela `parcial_calc`, criada sozinha).

### Contratos fechados pelo DNA (28/10/2026)

- A aba **Contratos fechados** passa a ter **toda a produção paga da Base DNA**. As propostas pagas que a fera não registrou como "Fechou" entram sozinhas, marcadas **pelo DNA**, com o valor do DNA (aprovado; senão, o digitado) e a data do pagamento (pelo acompanhamento das propostas; sem ela, a data de implantação).
- **Quem fica com o contrato** segue a mesma divisão da Reconquista:
  1. O **"Usuário Nome"** do DNA bate com uma pessoa cadastrada (primeiro nome e um sobrenome): o contrato vai para ela e para a loja dela, **inclusive as lojas Joy**, que digitam no código da franquia-mãe. Ex.: proposta no código 56677 digitada pela Elaine vai para a Joy Campo Grande; digitada por uma fera de Campo Grande vai para Rio de Janeiro - Campo Grande.
  2. Sem pessoa cadastrada: o nome na lista de feras da Joy (a mesma da Reconquista) leva para a loja Joy. Senão, vai para a loja do código da franquia (a mãe, nunca uma Joy). Nos dois casos fica **sem fera**, e o supervisor (ou acima) escolhe quem fechou em **Escolher a fera**. A escolha fica fixa.
- **Sem duplicar:** se a fera já registrou o "Fechou" (mesma ADE, ou mesmo CPF até 45 dias de diferença), vale o registro dela e o DNA não cria outro.
- A atualização roda a cada Base DNA enviada e, no máximo, a cada 10 minutos ao abrir a aba. Uma proposta que deixa de estar paga sai da lista.
- O Excel e o "Copiar para o Excel" dos contratos fechados incluem os contratos pelo DNA (canal "DNA", situação "Pelo DNA").
- O banco ganha a tabela `fechados_dna` (criada sozinha).
- **Histórico inteiro da empresa sem deixar o site lento** (testado com 100 mil contratos pagos):
  - A aba **começa no mês atual** (o filtro "Fechado em" já vem em "Este mês"). Para ver todo o histórico, clique em **Em branco**. Com 100 mil contratos, isso leva cerca de 1,5 segundo; a busca e os filtros respondem na hora.
  - A lista mostra 300 contratos de cada vez (botão **Mostrar mais**). Os totais, o Excel e o "Copiar" consideram todos.
  - Os contratos do DNA só são baixados quando a aba Contratos fechados é aberta: o login não fica mais lento. Na atualização automática da tela, eles são baixados de novo no máximo a cada 10 minutos.
  - A atualização no servidor é incremental: processa só o que mudou desde a última vez (cerca de 0,3 segundo) e grava só as linhas alteradas. Ela processa tudo de novo só quando muda o cadastro de pessoas ou de lojas (cerca de 2 segundos com 100 mil propostas).
  - As respostas do servidor passam a ir compactadas (`.htaccess`): o histórico de 100 mil contratos baixa cerca de 1,4 MB.
- **Para o histórico aparecer**, a Base DNA precisa ter os períodos antigos: envie em Extração › Base DNA o relatório de Propostas Digitadas de cada período (por exemplo, mês a mês ou trimestre a trimestre, para o arquivo não passar do limite de envio do servidor).

### Calculadora › Indicação como ticket, com devolutiva e histórico (28/10/2026)

- Cada indicação virou um **ticket**. Clique no nome do cliente (ou em **Abrir ticket**) para ver o **histórico completo**, do envio até a finalização: quem enviou (com a observação), quem pegou, cada devolutiva e mensagem, e cada mudança de status, com data, hora e o nome de quem fez.
- **As duas partes conversam no ticket:** quem atende dá a **devolutiva** e quem enviou pode responder ou complementar. O coordenador de consignado também pode escrever.
- **Finalizar** (Concluída ou Sem sucesso) e **Devolver para a fila** agora são feitos no ticket e **pedem a devolutiva** (o que aconteceu com o cliente), que fica no histórico e quem enviou lê. Só quem enviou pode cancelar sem escrever nada, enquanto ninguém pegou.
- **Avisos:**
  - Na lista aparece **💬 N novas** quando há novidade da outra parte desde a última vez que a pessoa abriu o ticket, e embaixo do status a última devolutiva.
  - Chega aviso na tela (e notificação do computador, se estiver em outra janela) quando a outra parte escreve.
  - Com o ticket aberto, a mensagem nova aparece sozinha, sem apagar o que a pessoa está escrevendo.
- As indicações antigas mostram o envio e o status atual; o histórico detalhado vale daqui para frente.
- O banco ganha as tabelas `calc_ind_eventos` e `calc_ind_lidas` (criadas sozinhas).

### Calculadora inteira para o coordenador de consignado (28/10/2026)

- O **coordenador de consignado** passa a ver e cuidar de **toda a Calculadora**: Contratos (com Meses e o envio para a Parcial), **Indicação** (envia, pega da fila, atende, dá a devolutiva e finaliza os tickets) e **Documentos de clientes**.
- A Indicação continua fechada para supervisores, feras, estagiários e Fera Consignado até ser liberada (`INDICACAO_LIBERADO`).
- **Área de resposta de quem enviou** (28/10/2026):
  - No ticket, quem atende tem o botão **Perguntar a quem enviou**. A pergunta fica em amarelo no histórico e o ticket fica marcado **aguardando resposta**.
  - Para quem enviou, a aba Indicação mostra no topo o quadro **✋ Aguardando a sua resposta**, com a pergunta e um campo para **Responder** ali mesmo, sem abrir o ticket. O rascunho não se perde com a atualização ao vivo da tela.
  - Ao responder, a resposta vai para o histórico, quem atende recebe o aviso e o ticket sai do "aguardando". Finalizar ou devolver para a fila também tira o "aguardando".
  - Quem enviou também pode escrever a qualquer momento pelo ticket ("Mensagem para quem atende").
- **Documentos junto com a devolutiva** (28/10/2026):
  - No quadro **✋ Aguardando a sua resposta**, quem enviou tem o botão **📎 Anexar documentos** (PDF ou foto, até 2 MB cada, com o tipo do documento). Pode responder só com os documentos, sem texto. Os arquivos escolhidos não se perdem com a atualização ao vivo da tela.
  - No ticket, todos (quem enviou e quem atende) têm o campo **Anexar documentos do cliente**, que vale para a mensagem, a pergunta, a finalização e a devolução para a fila.
  - Os documentos entram nos Documentos da indicação (mesmo limite de 10 por indicação, guardados para sempre, com registro de quem enviou) e o histórico mostra "📎 Documentos anexados: …" com os nomes.
- Para quem atende, o botão **Enviar mensagem** foi trocado por **Necessário o envio de documentos**: manda a devolutiva "Necessário o envio de documentos." (mais o que estiver escrito no campo, ex.: quais documentos) e deixa o ticket aguardando a resposta de quem enviou. **Perguntar a quem enviou** continua para as outras perguntas.
- O aviso "aguardando resposta" do ticket aberto também se atualiza sozinho quando a outra parte responde.

### Calculadora no lugar da planilha de vendas (VENDA MÊS A MÊS) (28/10/2026)

- **Do ticket para o contrato:** ao clicar em **Finalizar: concluída** no ticket da Indicação, abre o formulário de contrato já preenchido com o cliente, o CPF, o telefone, a loja e o vendedor de quem enviou, a origem INDICAÇÃO e o "digitado por" igual a quem atende. Basta completar ADE, produto, banco, valores, convênio e prazo. O contrato fica ligado ao ticket: o ticket mostra os contratos dele e o histórico registra o lançamento. O botão **+ Lançar contrato na Calculadora** no ticket lança outro, se precisar.
- **Status iguais aos da planilha:** Digitado, Análise, Pendente, Saldo retornado, Pago, Cancelado e Reprovado. Quem atende muda o status em Contratos (um ou vários de uma vez), e cada mudança fica no histórico do contrato.
- **Aprovação do Pago pelo coordenador de consignado:**
  - Quando quem atende marca **Pago**, o contrato fica "Pago · aguardando aprovação" e **ainda não soma**.
  - O coordenador vê o aviso **✋ N pagos aguardando a sua aprovação** (de todos os meses) e, em **Revisar e aprovar**, aprova (passa a somar na Calculadora) ou devolve com motivo (volta para Análise). Tudo fica no histórico do contrato e do ticket.
  - O Pago marcado pelo próprio coordenador (ou superintendente/Master) já entra aprovado. Um Pago aprovado só o coordenador altera.
- **Fera Consignado (quem atende):** passa a ver a aba Contratos com **só os contratos dele** (os que lançou e os dos tickets que atende). Não vê Meses, Enviar para a Parcial nem Importar.
- **Histórico da planilha:** em Contratos › **Importar / colar do Sheets**, escolha o .xlsx da planilha de vendas. Cada aba de mês (ex.: "OUTUBRO 2026") vira o mês dos contratos; as colunas são achadas pelo cabeçalho de cada aba (que muda ao longo dos meses) e a aba "AUMENTO SALARIAL 2026" fica de fora (não tem mês no nome). Conferido com a planilha de 28/10: 24 abas, 4.399 contratos, de novembro/2024 a outubro/2026; os totais pagos dos meses de 2026 batem com os resumos da planilha "Todas Lojas" (ex.: janeiro R$ 193.312,37; fevereiro R$ 347.229,96; abril R$ 346.903,89; julho R$ 301.874,84).
  - ADE repetido (ou, sem ADE, o mesmo CPF, produto e valor no mesmo mês) fica de fora: dá para importar de novo sem duplicar.
  - A coluna **ATUALIZADO/LIBERADO** não é importada (tinha senhas de clientes) e observações com cara de senha também ficam de fora. **Apague essas senhas da planilha do Google Sheets.**
- O banco ganha as colunas `indicacao_id`, `aprovado_por` e `aprovado_em` em `calc_contratos` (criadas sozinhas).
- **Ver e baixar os documentos no ticket** (28/10/2026): o ticket tem a seção **Documentos do cliente**, com a miniatura das fotos e os botões **Ver** (abre numa aba nova) e **Baixar**. No histórico, os nomes em "📎 Documentos anexados" também viram links para ver e baixar (⬇). Atualiza sozinho quando a outra parte anexa. Cada abertura fica registrada, como na tela de Documentos. Quem enviou abre os documentos que ele mesmo mandou; o time da Calculadora abre todos.
- **Tudo na aba Documentos de clientes (anti-fraude)** (28/10/2026): a pesquisa por CPF ou nome agora mostra, para cada indicação, além dos documentos (com Abrir, Baixar e Quem abriu):
  - os **contratos lançados pelo ticket**, com status, ADE, produto, banco, valores, loja, vendedor, quem digitou, as datas e quem aprovou o Pago;
  - o **histórico completo do atendimento** (envio, quem pegou, perguntas, respostas, devolutivas, documentos anexados com links, mudanças de status e o lançamento do contrato).
  - No fim, **todos os contratos da Calculadora com os mesmos CPFs**, inclusive os que não vieram de indicação (ex.: os importados da planilha), para cruzar.

### Calculadora › Calculadora interna (28/10/2026)

- Nova aba **Calculadora interna**, ao lado de Contratos, para o coordenador de consignado, o superintendente e o Master (o Fera Consignado não vê).
- Faz a mesma conta da planilha CALCULADORA INTERNA (célula D5): **Pago a contar (valor da calculadora) = (Valor do contrato ÷ 8) × TX**. Exemplo da planilha: R$ 660,30 com TX 4,5 dá R$ 371,42.
- Várias linhas de uma vez (com o total), **Copiar** (para colar no Excel ou no WhatsApp) e **Lançar contrato**, que abre o formulário de contrato já com o valor do contrato, o valor da calculadora e o TX. O divisor (8) fica na tela, caso mude um dia.
- No formulário de contrato há o campo **TX**: ao preencher, o valor da calculadora é calculado sozinho com a mesma conta (e recalcula se o valor do contrato mudar).

### Calculadora › Acompanhamento (28/10/2026)

- Nova aba **Acompanhamento** (ao lado da Calculadora interna) para o controle dos contratos digitados para a Calculadora, porque muitos demoram a ter o retorno do saldo.
  - **Quadro por status** (a visão padrão): uma coluna para cada status em aberto (Digitado, Análise, Pendente, Saldo retornado, Pago aguardando aprovação), com a quantidade e o valor de cada coluna. Cada cartão mostra cliente, ADE, produto, banco, valor da calculadora, loja, vendedor, quem digitou, a observação (retorno da CIP) e **há quantos dias** está em aberto: borda amarela de 16 a 30 dias e vermelha acima de 30.
  - **Lista em aberto** e **Finalizados** (Pago, Cancelado e Reprovado, por período), com busca (inclusive pela ADE antiga), filtros por quem digitou, status e tempo em aberto, e **Baixar Excel**.
  - Os contratos em aberto são de **todos os meses**, não só do mês escolhido em Contratos.
- **Sem digitar o contrato de novo:**
  - **Status**: muda o status, a data do pagamento e a observação ali mesmo (o Pago de quem não é coordenador vai para a aprovação).
  - **Trocar ADE**: quando o sistema do consignado gera outra ADE para o mesmo contrato (ex.: portabilidade), troca só a ADE. A anterior fica guardada no contrato (aparece como "antes …"), no histórico do contrato e do ticket, e a busca acha pela ADE antiga. Importar a planilha de novo não duplica um contrato pela ADE antiga.
- O coordenador de consignado (e acima) vê todos; o Fera Consignado vê só os dele. A aba mostra no título quantos estão em aberto há mais de 30 dias.
- O banco ganha a coluna `ades_anteriores` em `calc_contratos` (criada sozinha).

## Documentos de clientes: acesso e tudo atrelado ao cliente (29/10/2026)
- Quem vê a aba **Calculadora › Documentos de clientes**: coordenador de consignado, **coordenadora da qualidade**, superintendente e Master. A coordenadora da qualidade só consulta (abre e baixa documentos; não tira documentos nem mexe em contratos). Cada documento aberto continua registrado em "Quem abriu".
- A busca (CPF ou nome) agora traz tudo o que está ligado ao cliente, mesmo sem ticket na Indicação:
  - documentos e histórico de cada ticket;
  - contratos da Calculadora (inclusive os importados da planilha de vendas);
  - pagos no DNA (Contratos fechados), com loja, usuário do DNA e fera atribuída;
  - fechados registrados pelas feras na Agenda.
- Os resultados ficam agrupados por CPF (ou pelo nome, quando não tem CPF). Até 100 clientes por busca.

## Transferências como aba própria (29/10/2026)
- A aba **Transferências** saiu do menu "Cadastro" e fica à vista na barra de abas da Principal, logo à direita de **Refins**. O menu "Cadastro" continua com Equipe e Usuários.

## Aviso de nova versão (29/10/2026)
- Quando uma atualização troca o `index.html` no servidor, quem está com o Joy 360 aberto vê, em até 15 segundos, um aviso amarelo no canto de cima: **"Nova versão disponível. Clique aqui para atualizar"**. Ao voltar para a aba, aparece na hora. Um clique recarrega a página já com a versão nova.
- Com a janela em segundo plano, também sai uma notificação no computador (para quem permitiu as notificações do Joy 360).
- Usa a mesma consulta leve do "ao vivo" (o servidor devolve uma marca da versão do `index.html`); não precisa configurar nada.
- Esta primeira vez, quem já estava com a página aberta precisa recarregar uma vez (F5). Daí em diante, o aviso aparece sozinho a cada atualização.

## Ticket da Indicação: print dos contratos e WhatsApp (29/10/2026)
- **Print da tela no ticket:** quem atende (Fera Consignado) tira o print dos contratos disponíveis (Print Screen ou Windows + Shift + S) e aperta **Ctrl+V** no ticket, ou clica em **📋 Colar print**. O print entra como anexo, já com o tipo "Print dos contratos disponíveis", e aparece em miniatura antes de enviar.
- Ao enviar (devolutiva, pergunta ou finalização), o print aparece **em miniatura no histórico**, e quem enviou o cliente (a loja) vê e baixa, para mostrar ao cliente. Quem enviou passa a abrir os arquivos que quem atende anexou no ticket dele; os reaproveitados de outras indicações continuam fechados.
- O print vale só para aquele atendimento: não é oferecido para reaproveitar numa nova indicação do mesmo CPF.
- **Ligar / WhatsApp:** no ticket e na lista da Indicação, quem está atendendo (e a coordenação) tem os botões Ligar e WhatsApp com o telefone do cliente, iguais aos da Agenda de retornos. Na fila (antes de pegar) os botões não aparecem.

## Calculadora › Relatório de indicações (29/10/2026)
- Aba nova ao lado da Indicação, para a gestão acompanhar a Indicação como o Relatório da Principal.
- Período com atalhos (Hoje, Ontem, 7 dias, 30 dias, Este mês); por padrão abre no dia de hoje.
- Quadro: indicados no período (e a média por dia), na fila agora, em atendimento agora (e quantos aguardam resposta da loja), concluídas (com a conversão) e contratos pagos (com o valor da calculadora).
- Quantos foram indicados em cada dia do período.
- Tabela por **regional › loja › quem indicou**: indicados, na fila, em atendimento, aguardando resposta, concluídas, sem sucesso, canceladas, conversão, contratos lançados, pagos, valor da calculadora e o tempo médio até alguém pegar o cliente.
- Tabela de **atendimento** (quem pegou os clientes): pegou, em atendimento, concluídas, sem sucesso, conversão, contratos, pagos, valor, tempo até pegar e tempo de atendimento.
- **Baixar Excel**: abas Lojas, Atendimento, Por dia e Indicações (a lista, com filtro).
- Quem vê: coordenador de consignado, coordenadora da qualidade, superintendente e Master (tudo). Quando a Indicação for liberada para as lojas (`INDICACAO_LIBERADO = true`), o regional vê as lojas da regional dele e o supervisor, a loja dele.

## Indicação: CPF, telefone e tipo obrigatórios (29/10/2026)
- No "+ Enviar cliente", passam a ser obrigatórios o **nome**, o **CPF** (válido), o **telefone com DDD** e o **tipo do cliente**: **Consignado** ou **CLT/FGTS/Pessoal**. O servidor também confere (não dá para enviar sem).
- Quem pega o ticket vê o tipo escolhido: na fila e nas listas da Indicação (ao lado do nome), no topo do ticket, em Documentos de clientes e no Excel do Relatório de indicações (coluna "Tipo").
- O banco ganha a coluna `produto` em `calc_indicacoes` (criada sozinha). As indicações antigas ficam sem tipo.

## Calculadora liberada para todos, pela hierarquia (29/10/2026)
- `INDICACAO_LIBERADO = true` (no `servidor.php` e no site). O menu **Calculadora** aparece para cada um com o que o cargo pode ver:
  - **Fera, estagiário e supervisor:** Indicação, para enviar clientes (+ Enviar cliente) e acompanhar os que enviaram (ticket, devolutivas, respostas).
  - **Supervisor:** também vê, só para acompanhar, as indicações da loja dele ("Da minha loja") e o Relatório de indicações da loja.
  - **Regional:** acompanha as indicações das lojas da regional ("Da minha regional") e o Relatório de indicações da regional.
  - **Fera Consignado:** a fila da Indicação (pega e atende), Contratos e Acompanhamento só dos dele.
  - **Coordenador de consignado, superintendente e Master:** tudo. **Coordenadora da Qualidade:** Relatório de indicações e Documentos de clientes.
- Quem só acompanha (supervisor/regional em ticket de outra pessoa) lê o histórico, mas não escreve no ticket e não abre os documentos do cliente: eles aparecem como "guardado". Documentos continuam só com quem enviou, quem atende e a coordenação.

## Cargo Financeiro e aba Financeiro (29/10/2026)
- Novo cargo **Financeiro** (em Usuários › Nível). Fica no mesmo degrau do coordenador (o superior precisa ser o superintendente ou o Master); o superintendente e o Master cadastram.
- Nova seção **Financeiro** no menu lateral, logo abaixo da **Extração**. Veem: superintendente, Master e o cargo Financeiro.
- O cargo Financeiro só vê a aba Financeiro: não tem Principal, Calculadora, Parcial, Campanhas nem o sino. O servidor também bloqueia (só deixa o básico do site e o que for do Financeiro).
- O conteúdo da aba ainda vai ser definido.

## Indicação: quadro clicável (29/10/2026)
- Os números do topo da Indicação (Na fila, Em atendimento, Minhas em atendimento) são clicáveis, como na Agenda de retornos: o clique mostra só aqueles clientes e o quadro escolhido fica destacado.
- Nova visão **Em atendimento** (todos os que estão sendo atendidos agora), entre a Fila e as Minhas.

## Seguros: LUIZ FELIPE DE SOUZA OLIVEIRA sempre na Joy Barra do Piraí (30/10/2026)
- Todo seguro no nome de **LUIZ FELIPE DE SOUZA OLIVERA** (como vem escrito no BI) ou **OLIVEIRA** conta para o time **Joy Barra do Piraí**, no Painel FAM + MED e na Produção do dia, qualquer que seja a franquia em que o seguro aparece no BI.
- A lista fica em `SG_FERAS_JOY` no `servidor.php` (nome exato, sem diferença de acento ou maiúsculas). Para incluir outra pessoa numa loja Joy, é só acrescentar o nome ali.
- Vale a partir da próxima exportação do BI enviada (automática ou manual); os painéis já guardados só mudam quando o BI for enviado de novo.

## HTTPS obrigatório (30/10/2026, LGPD)
- O `.htaccess` agora redireciona todo acesso `http://` para `https://` (funciona também quando a hospedagem usa proxy) e manda o navegador usar sempre https neste site por 1 ano (HSTS). O `servidor.php` também envia o HSTS.
- Se um dia o certificado SSL do domínio for desligado na Hostinger, o site deixa de abrir: reative o SSL no painel da Hostinger (não volte o .htaccess).

## Financeiro › Fechamento mensal (30/10/2026)
- Uma vez por mês, o Financeiro (ou o superintendente / Master) clica em **Enviar fechamento** e escolhe a **planilha oficial do fechamento** (.xlsx, no formato do "Fechamento Oficial JOY": abas RESUMO, CUSTOS & DESPESAS GERAIS, IMPOSTOS E TAXAS e FOLHA COM RATEIO). O mês vem da célula B1 da aba RESUMO (dá para mudar). Enviar de novo o mesmo mês substitui o anterior.
- Antes de salvar, o site **confere** a soma dos lançamentos de cada unidade com a RECEITA TOTAL e o SALDO TOTAL da planilha e avisa se algo não bater.
- O painel (estilo BI), com filtros no topo que valem para tudo: **mês**, **visão** (Consolidado, Help, Help novas — franquias a partir da 56551 —, Joy) e **unidade**:
  - **Visão geral:** resultado (com a comparação com o mês anterior), receita, custos, margem e produção CNC; resultado por unidade (clique numa unidade para ver só ela); "Da receita ao resultado" (de onde vem a receita e para onde vão os custos); evolução mês a mês (a partir do 2º mês); tabela das unidades, ordenável.
  - **DRE por unidade:** todos os lançamentos da aba RESUMO, unidade por unidade, em R$ ou em % da receita.
  - **Despesas** e **Impostos:** por natureza e por centro de resultado (clique para filtrar), busca e a lista de títulos.
  - **Folha:** por filial e por função, pessoas, total e média.
- **Baixar Excel:** abas Unidades, DRE, Despesas, Impostos e Folha (totais), seguindo os filtros da tela.
- **LGPD:** das abas de produção (com nomes e CPFs de clientes) nada é guardado; da folha, só os totais por filial, setor e função, sem o nome das pessoas.
- O banco ganha a tabela `fin_fechamentos` (criada sozinha).

## Atalhos de datas: só o clicado fica marcado (30/10/2026)
- Quando dois atalhos dão as mesmas datas (ex.: "30 dias" e "Este mês" num dia 30; "Hoje" e "Este mês" no dia 1º; "7 dias" e "Este mês" no dia 7), fica marcado só o que foi clicado. Sem clique (tela abrindo), fica o "Este mês".
- Vale em todo o site: Relatório, Contatos, Contratos fechados, Oportunidades perdidas, Seguros, Refins e Relatório de indicações.
- "30 dias" = os últimos 30 dias contando hoje; "Este mês" = do dia 1º do mês até hoje.

## Indicação: transferir ticket (30/10/2026)
- No ticket, o coordenador de consignado (e o superintendente e o Master) tem o botão **↪ Transferir ticket**: escolhe um **Fera Consignado** (ou outro coordenador de consignado) ativo e escreve o **motivo**.
- O ticket passa para a pessoa escolhida já **em atendimento**, com todo o histórico, documentos e contratos, e aparece na hora em "Minhas em atendimento" dela. Vale também para ticket ainda na fila (vira atribuição direta).
- A transferência fica no histórico do ticket ("transferiu o ticket: de Fulano para Ciclano. Motivo: …"). Ticket finalizado não é transferido.
- Fera Consignado não transfere (o servidor recusa).

## Indicação: histórico dos finalizados e justificativa do "sem sucesso" (30/10/2026)
- Nova visão **Finalizados** na Indicação (para todos que veem a Indicação), com o histórico dos tickets concluídos, sem sucesso e cancelados, pela hierarquia (o servidor filtra):
  - coordenador de consignado, superintendente e Master: todos;
  - regional: os das lojas da regional dele (e os que enviou);
  - supervisor: os da loja dele (e os que enviou);
  - Fera Consignado: os que ele atendeu (e os que enviou);
  - fera / estagiário: os que ele enviou.
- Período pela data da finalização (atalhos Hoje, 7 dias, 30 dias, Este mês, 90 dias), filtros por resultado, justificativa e tipo, busca, quadro com as justificativas mais comuns (clique para filtrar), "Ver ticket" e **Baixar Excel**.
- **Finalizar: sem sucesso** passa a pedir uma **justificativa** (lista: Sem margem, Sem saldo / valor baixo, Cliente desistiu, Cliente não atende, Restrição / bloqueio do benefício, Documentação pendente ou inválida, Taxa ou condição não aceita, Fechou em outro lugar, Não é público do produto, Outro), além da devolutiva escrita. A justificativa fica no histórico do ticket e todos os envolvidos veem.
- Na lista do dia a dia, o Fera Consignado passa a ver só os finalizados dele (antes via os de todos).
- O banco ganha as colunas `motivo` e `finalizado_em` em `calc_indicacoes` (criadas sozinhas). Tickets finalizados antes desta versão usam a data da última alteração.

## Indicação: aviso de novidade só para quem está no ticket (30/10/2026)
- O aviso de mensagem/devolutiva nova (o "💬 nova(s)" na lista, a mensagem na tela, o som e a notificação do computador) vai só para **quem enviou** o cliente e **quem está atendendo** o ticket. Os outros Fera Consignado (e a coordenação, quando não está no ticket) não são mais avisados.

## Desempenho (30/10/2026)
- O `index.html` instalado agora vem **minificado** (CSS e JavaScript sem espaços e comentários): de ~1,19 MB para ~0,95 MB (≈ 287 KB compactado no envio, com o mod_deflate do .htaccess). O navegador baixa e lê o site mais rápido. O código legível continua no `app.html` (fonte de desenvolvimento); o `index.html` é gerado a partir dele.
- O logotipo e as imagens das campanhas e dos documentos passam a ter largura e altura declaradas, para a tela não "pular" enquanto carregam.

## Indicação: corrigir dados do cliente + erro de "collations" (30/10/2026)
- No ticket, o coordenador de consignado (e o superintendente e o Master) tem o botão **✎ Corrigir dados**: corrige **nome, CPF, telefone e tipo** digitados errado por quem indicou, com uma observação opcional. O histórico do ticket registra o valor antigo e o novo de cada campo ("CPF: 390.533.447-05 → 123.456.789-09"), com o nome de quem corrigiu. Fera Consignado e lojas não corrigem (o servidor recusa).
- Corrigido o erro **"SQLSTATE[HY000]: 1267 Illegal mix of collations (utf8mb4_unicode_ci) and (utf8mb4_bin) for operation '<>'"** em Documentos de clientes: a conferência de "arquivo repetido em outro cliente" comparava o CPF dentro do MySQL; agora a comparação é feita no PHP.

## Campanhas: imagem inteira, sem corte (30/10/2026)
- O cartão da campanha deixou de cortar a imagem em 2:1: a arte aparece **inteira**, e o cartão acompanha o formato (banner horizontal ou cartaz em pé). Na lista, artes muito altas ficam limitadas (até 560 px) e centralizadas; abrindo a campanha, aparece grande.
- Ao enviar a imagem, a redução de tamanho passou a ser pelo lado maior (até 1600 px), então cartaz em pé fica com a mesma nitidez de banner.
- Atualização (30/10/2026): as campanhas ficam **uma por linha, ocupando a largura toda** (as próximas logo abaixo). A arte aparece inteira; cartaz em pé fica centralizado, com altura de até ~78% da tela.

## Extração: mudança de mês no Acumulado CNC e no Número mágico (30/10/2026)

- No topo das abas **Acumulado CNC** e **Número mágico** há uma barra com o mês em uso e a lista dos meses fechados, como nos Contratos da Calculadora.
- **Começar <próximo mês>**: guarda o mês atual no histórico e zera a extração para o mês novo. Quando chega uma extração de um mês novo, o mês anterior também é guardado sozinho.
- Mês fechado: abre só para leitura, com o aviso no topo. **Reabrir este mês** traz o mês de volta como atual (o que estava em uso vai para o histórico).

## Campanha nova em destaque (30/10/2026)

- Quem ainda não marcou **Li e entendi** numa campanha ativa vê uma janela no meio da tela ao entrar no Joy 360, e também quando uma campanha nova entra no ar com o site aberto.
- Botões: **Li e entendi** (registra a leitura e mostra a próxima, se houver), **Abrir a campanha completa** e **Ver depois** (volta na próxima vez que a pessoa abrir o Joy 360).
- Quem cuida das campanhas e o perfil Financeiro não veem a janela.

## Campanha por hierarquia (30/10/2026)

- No cadastro da campanha há o campo **Quais hierarquias veem**, com as opções Regionais, Supervisores, Feras e Estagiários. Dá para marcar uma ou mais; quando todas estão marcadas, a campanha vale para todo mundo.
- Esse campo se combina com o **Para quem vale**. Por exemplo, "Uma regional RJ1" com "Supervisores" faz a campanha aparecer só para os supervisores da RJ1.
- Só quem está no público escolhido vê a campanha, recebe a janela de aviso e entra na conta do "Quem leu".
- O cartão mostra o público. Exemplo: "Todas as lojas · Supervisores".
- A Coordenação, a Qualidade e quem está acima continuam vendo todas as campanhas.
- No banco, a coluna `campanhas.niveis` é criada sozinha no primeiro acesso.

## Extração: escolher o mês da extração e virar o mês do Número mágico separado (03/11/2026)

- **Buscar no DNA** tem o campo **Mês do Acumulado CNC**: o mês atual (até hoje) ou um dos 3 meses anteriores (do dia 01 ao último dia). Se o mês escolhido já estiver fechado, a produção vai para ele e o mês atual não muda.
- **★ Enviar CNC** pergunta o mês (mm/aaaa). Para aparecer a pergunta, gere e arraste o favorito de novo (Extração › Acumulado CNC › ★ Enviar CNC).
- **Enviar extração (.csv)** com arquivos de um mês que já fechou atualiza esse mês fechado.
- Cada aba tem o próprio mês. No Número mágico, **Começar <mês>** guarda só o Número mágico do mês que está fechando; o Acumulado CNC segue no mês dele. **Reabrir este mês** também vale só para a aba em que você está.
- Enquanto o Número mágico estiver num mês anterior ao do Acumulado CNC (ex.: fechando outubro já em novembro), ele usa a produção guardada do Acumulado CNC daquele mês, inclusive no Excel e no "Enviar parcial para o time".
- Fluxo para fechar outubro já em novembro: Acumulado CNC › Buscar no DNA › Mês = outubro → Número mágico (outubro) › Enviar parcial para o time → Começar novembro → Enviar planejamento de novembro.

## Número mágico: aba "Fechamento" no Excel (03/11/2026)

- O **Baixar Excel (.xlsx)** da Extração › Número mágico agora traz primeiro a aba **Fechamento**, feita para o fechamento do mês. Nela, as lojas aparecem na ordem do planejamento, agrupadas por regional, sem posição e sem as cores de desempenho.
- A aba mostra estes quadros:
  - **Coordenadoras**;
  - **Times**, com a linha de Total;
  - **Feras**, agrupadas por time.
- As colunas são as quantidades e os valores de Super Conta e de Novo + Inativo, o Total NM, o Desafio e o Atg %. A aba não traz Diária nem Projeção.
- As abas Acompanhamento e Acompanhamento FERAS continuam iguais.

## Relatório: média por dia útil e calendário de dias úteis (03/11/2026)

- A média por dia do Relatório (Principal › Relatório, na tela e no Excel) agora divide pelos **dias úteis** do período, e não mais por todos os dias corridos.
- Dia útil é de segunda a sexta, menos os feriados. Sábado e domingo nunca contam.
- Se o período ainda não terminou, a conta vai só até hoje, e o dia de hoje conta.
- Abaixo do período aparece, por exemplo, "Média por dia sobre 20 dias úteis (01/10 a 31/10)", junto com o link **Dias úteis do mês**.
- **Dias úteis do mês** abre um calendário que vale para todas as lojas:
  - Num mês que ninguém ajustou, já vêm marcados os feriados nacionais (inclusive Carnaval, Sexta-feira Santa e Corpus Christi, que mudam de data) e o de São Jorge (estadual RJ).
  - O superintendente e o Master clicam num dia para marcá-lo como feriado (por exemplo, um municipal), podem dar um nome a ele, e salvam.
  - As outras pessoas só veem o calendário.
- No Excel, os dias úteis ficam na célula **D3** da aba Relatório, e todas as médias por dia (inclusive as da aba Feras) dividem por ela. Para fazer uma conta diferente, basta mudar o número nessa célula.
- O calendário fica guardado no banco (tabela `sistema`, chave `dias_uteis`). A atualização não cria tabela nova.

## Extração › Dias úteis do mês: calendário único, com feriados por loja (03/11/2026)

- O calendário de dias úteis agora tem aba própria: **Extração › Dias úteis do mês**. No Relatório ficaram só a informação dos dias úteis e um atalho para a aba, que aparece só para quem tem acesso à Extração.
- Clique num dia de segunda a sexta e escolha uma opção:
  - **Dia útil**.
  - **Feriado em todas as lojas**.
  - **Feriado só em algumas lojas**, para feriados estaduais e municipais. Nesse caso, marque as lojas uma a uma ou a regional inteira.
- Dê um nome ao feriado e clique em **Salvar**. Sábado e domingo nunca contam.
- Mês sem calendário salvo: entram só os feriados nacionais (inclusive Carnaval, Sexta-feira Santa e Corpus Christi, que mudam de data). O feriado de São Jorge saiu do padrão: marque-o como feriado das lojas do RJ.
- **Onde o calendário é usado:**
  - **Relatório:** cada loja e cada fera usam os dias úteis da loja, já sem os feriados locais. A média da empresa e a das regionais usam os feriados de todas as lojas. No Excel, a loja com feriado local divide por `($D$3 - n)`.
  - **Número mágico:** os dias úteis do mês vêm do calendário quando o mês estiver salvo; se não estiver, valem os do planejamento. Os dias percorridos são os dias úteis do dia 01 até o último pagamento.
  - **Seguros (painel FAM + MED):** os dias úteis vêm do calendário. Os feriados que foram cadastrados nas Metas de seguros continuam valendo, mas o campo de feriados saiu de lá.
  - O Número mágico e os Seguros usam só os feriados de todas as lojas.
- O calendário fica guardado no banco (tabela `sistema`, chave `dias_uteis`), com os campos `fora`, `locais` e `nomes`.

## A seção "Extração" passou a se chamar "Dados" (03/11/2026)

- No menu, a seção agora aparece como **Dados**, com as mesmas abas de antes: Acumulado CNC, Digitadas do dia, Número mágico, Base DNA e Dias úteis do mês. Quem tem acesso continua o mesmo: superintendente e Master.
- Os avisos e as dicas do site também passaram a dizer "Dados". Os favoritos do DNA continuam funcionando e não precisam ser gerados de novo.
- Nas seções anteriores deste arquivo, onde aparece "Extração", leia "Dados".

## Seguros: "Enviar fechamento do mês" e textos legíveis nos tickets (03/11/2026)

- **Parcial › Seguros › Enviar fechamento do mês**: um envio novo, só para o fechamento do mês. Ele recebe a exportação do BI com estas colunas: **Consultor, Franquia, Produto Seguro, Data Digitação, Qtd Contrato e Qtd Seguro**.
  - Qtd Contrato entra no painel como **Digitado**.
  - Qtd Seguro entra como **Formalizado**, que é o que conta para a meta.
  - As linhas de cada dia são somadas por franquia, consultor e produto.
- Ao enviar, escolha o mês do fechamento. Se a exportação trouxer o filtro "Mês/Ano - Produção" (por exemplo, out/26), ele precisa ser o mesmo mês escolhido.
- O painel FAM + MED desse mês passa a ser o do fechamento:
  - todos os dias úteis entram como percorridos;
  - valem as Metas de seguros do mês;
  - a última parcial do mês é substituída;
  - no topo aparece o selo "Fechamento do mês".
- **Enviar exportação do BI** continua igual, para a parcial do dia a dia. Se alguém mandar por ele o arquivo de fechamento, o site avisa para usar o botão certo.
- **Tickets da Indicação:** os textos do histórico agora usam as cores do tema, e o texto fica legível também no modo escuro. Antes, o fundo ficava claro e o texto claro sumia.

## Reconquista: data de validação das promessas do "Checar promessas (BI)" (03/11/2026)

- Cada adesão que aparece em promessa na checagem do BI guarda a **data da primeira checagem em que apareceu**. Essa é a data em que ela entrou no sistema. Ela fica no banco, na tabela `sistema`, chave `rq_bi_entradas`, e não muda nas checagens seguintes.
- **Essa data é a que conta para a meta.** No Relatório da Reconquista e em "Viraram promessa", a promessa do BI conta no período ou mês em que foi validada, para quem fez o último contato. Se não houve contato, conta para a loja.
- A exceção é o contato registrado como "Gerou promessa": esse continua contando na data do contato.
- A origem da promessa mostra a data. Por exemplo: "Promessa no BI · validada em 03/11/2026".
- A janela "Checar promessas no BI" mostra um **histórico**: quantas promessas entraram em cada data de validação. O aviso que aparece depois de cada checagem também diz quantas entraram naquela vez.
- As promessas que já estavam na última checagem antes desta atualização ficam com a data dessa checagem.

## Reconquista: Histórico das promessas (BI) (03/11/2026)

- Cada "Checar promessas (BI)" agora fica guardada no banco, nas tabelas novas `rq_bi_checagens` e `rq_bi_eventos`. Elas são criadas sozinhas no primeiro acesso depois da atualização.
- Para cada checagem ficam registrados:
  - quantas adesões estavam em promessa;
  - as que **entraram**;
  - as que **saíram**;
  - as que **mudaram de status** (por exemplo, PROMESSA → RECONQUISTA).

  A comparação é sempre com a checagem anterior.
- Reconquista › **Histórico das promessas** mostra:
  - um resumo e um gráfico da evolução;
  - a tabela das checagens (clique numa para ver as adesões);
  - a **linha do tempo** de uma adesão (entrou, saiu, voltou…);
  - um Excel com todo o histórico, nas abas Evolução e Entradas e saídas.
- A última checagem feita antes desta versão vira o "ponto de partida" do histórico.
- **Promessa validada que sai da carteira do BI (atualizado em 03/11/2026):** fica registrada como "Saiu" no histórico, mas **continua contando no mês em que entrou**. Assim, o total de cada mês fica como foi feito.
  - A data de entrada é a da primeira validação e não muda mais, mesmo que a promessa saia e volte.
  - O status do DNA dela não é alterado: se ela voltar a FDR, volta para a lista de trabalho.
  - A origem mostra, por exemplo, "Promessa no BI · validada em 03/11/2026 · saiu do BI em 10/11/2026".

## Novo Consig: Super Conta no Acumulado CNC, no Número mágico e nas Digitadas do dia (03/11/2026)

- **Favorito "★ Novo Consig"**: gere em Dados › Acumulado CNC › **★ Novo Consig** e arraste o botão para a barra de favoritos do Chrome.
  - Entre no Novo Consig normalmente e clique no favorito. Ele pergunta quantos dias buscar (até 30; vem 30) e lê as propostas de todas as lojas, dia a dia.
  - Fica só com a **Super Conta** ("Portabilidade do benefício para Bmg"). Abre cada uma para ler o **CPF de quem digitou** e, nas pagas, a data da etapa **"Em pagamento - Crédito enviado"** concluída.
  - Manda tudo para o Joy 360. Leva de 1 a 3 minutos, com um aviso no canto da tela.
  - Ele usa a própria sessão aberta no portal: nenhuma senha passa pelo Joy 360, e o nome e o CPF dos clientes não são enviados.
- **Onde entra:** as Super Contas ficam guardadas na tabela nova `nc_propostas`. Na hora de mostrar, são juntadas como "Super Conta BMG - INSS", com origem "Novo Consig":
  - **Acumulado CNC:** as pagas, no dia do "Em pagamento - Crédito enviado", com o valor liberado. Isso vale também para os meses fechados.
  - **Número mágico:** entram pelo Acumulado CNC.
  - **Digitadas do dia:** as digitadas no dia e as pagas no dia. A situação vem com "(Novo Consig)".
  - Uma proposta "Paga" que ainda não tem a etapa "Em pagamento - Crédito enviado" concluída só entra quando essa etapa concluir.
- **Digitadores do Novo Consig** (botão no Acumulado CNC): no portal, a proposta mostra só o CPF de quem digitou.
  - Aqui você cadastra o **nome de cada CPF** (tabela `nc_digitadores`). Os nomes que o portal mostra na lista de usuários das lojas são preenchidos sozinhos.
  - Com o nome igual ao cadastro das lojas Joy, a venda sai da franquia e vai para a loja Joy, como no DNA. Sem nome, aparece o CPF.
- O "Enviar extração", o "★ Enviar CNC" e o "Buscar no DNA" não apagam as Super Contas do Novo Consig, porque elas ficam numa tabela separada.
- Banco de dados: as tabelas `nc_propostas` e `nc_digitadores` e a coluna `perfis.token_dna_nc` são criadas sozinhas no primeiro acesso.
- **Digitadores das lojas Joy (já cadastrados no código, 03/11/2026).** Cada CPF abaixo recebe o nome da fera do cadastro das lojas Joy, e a Super Conta digitada por ele vai para a loja Joy:
  - Joy São Gonçalo: CPF 150.933.827-60.
  - Joy Barra do Piraí: CPF 101.171.767-02.
  - Joy Campo Grande: CPF 108.399.597-96.
  - Joy São Francisco: CPF 176.592.007-80.

  Um nome digitado em "Digitadores do Novo Consig" vale mais que esse cadastro.

## Reconquista: a data de validação vale a partir de 04/11/2026 (03/11/2026)

- Com a mudança de hoje, todas as promessas que já estavam na checagem do BI ganharam a data da checagem (03/11). Por isso elas caíram de uma vez no período atual: o Relatório mostrou 135 em "Viraram promessa".
- **Decisão:** a regra nova vale **a partir de 04/11/2026** (constante `RQ_BI_DATA_INICIO` no servidor.php):
  - **Validadas até 03/11, inclusive as de hoje:** contam **como antes**. A data é a da promessa no BI (dt_promessa) ou a do contato, e não aparece "validada em".
  - **Validadas a partir de 04/11:** contam no dia da checagem em que entraram e mostram "validada em dd/mm".
- O histórico das checagens (entradas, saídas e mudanças) continua sendo guardado normalmente.

## Novo Consig marcado no Acumulado CNC e nas Digitadas do dia

- As Super Contas que vieram do Novo Consig ganham uma etiqueta roxa **Novo Consig** (com a quantidade) nas linhas de franquia, loja Joy, time e consultor, e as linhas delas ficam com uma barra roxa à esquerda.
- Nas duas abas há uma tabela **Super Contas do Novo Consig** só com elas, para o acompanhamento: no Acumulado (proposta, pagamento, digitação, time, digitador, valor) e nas Digitadas (proposta, digitada em, situação/etapa, time, digitador, valor digitado e aprovado, e se conta na digitação ou na aprovação do dia).
- Nos Excel do Acumulado e das Digitadas, a aba Base tem a coluna **Sistema** (DNA ou Novo Consig) para filtrar.
- Os números continuam os mesmos: as Super Contas do Novo Consig já estavam somadas; agora só ficam identificadas.

## Novo Consig: loja pelo código e lojas Joy pelo CPF do digitador

- No Acumulado CNC (e nas Digitadas e no Número mágico), cada Super Conta do Novo Consig vai para a franquia pelo **código da loja** do Novo Consig, que é o mesmo código das franquias no DNA (zeros à esquerda são ignorados: 055724 = 55724).
- As lojas Joy vão sempre pelo **CPF do digitador** (São Gonçalo, Barra do Piraí, Campo Grande e São Francisco), mesmo se alguém tiver cadastrado outro nome para esses CPFs em "Digitadores do Novo Consig".

## Novo Consig: data do pagamento pelo "Proposta paga/concluída"

- O favorito "★ Novo Consig" agora abre o **Histórico** de toda Super Conta que ainda não está paga nem cancelada (antes só abria as que o Novo Consig já marcava como "Paga"). Muitas pagas continuam aparecendo como "Em Andamento" na lista, porque ainda falta a confirmação do banco de destino.
- A data do pagamento é a da etapa **"Proposta paga/concluída"** concluída. Se ela não existir, vale a do "Em pagamento - Crédito enviado". Encontrada a data, a proposta conta como paga no Acumulado CNC, nas Digitadas do dia e no Número mágico.
- **É preciso pegar o favorito "★ Novo Consig" de novo** (Dados › Acumulado CNC › ★ Novo Consig) e substituir o antigo na barra de favoritos.

## "Ignorar as digitações do último dia" só com o mês aberto

- A opção só aparece (e só tira propostas da conta) quando o Acumulado CNC é do **mês atual**. Num mês que já acabou, ou ao ver um mês fechado em Dados, ela some e tudo entra na conta, mesmo que tenha ficado marcada antes. Vale para o Acumulado CNC, o Número mágico, a parcial e os Excel.

## Novo Consig: Consignado INSS, Consignado Privado e alertas das propostas

- O mesmo favorito **"★ Novo Consig"** agora também traz:
  - **Consignado INSS** (Empréstimo + Refinanciamento do INSS) e **Consignado Privado** (Consignado Privado Trabalhador): **só os pagos**, com a data em que a proposta ficou paga (sem abrir o histórico), o valor liberado, a loja e quem digitou.
  - Os **alertas ativos** das propostas (ex.: "Anuência necessária após averbação": o cliente precisa aceitar o contrato no Meu INSS até a data).
- **Dados › Consignado INSS** e **Dados › Consignado Privado** (abas novas): produção paga do mês por franquia (pelo código da loja do Novo Consig), lojas Joy (sempre pelo CPF de quem digitou), por digitador e a lista das propostas. Escolha o mês e baixe o Excel.
- **Alertas no sino:** cada alerta avisa o **Coordenador de consignado**, o **supervisor** e os **feras da loja** que cuida da proposta, e **quem digitou** (quando tem login no Joy 360). Lojas Joy: pelo CPF de quem digitou. Aparece "Novo Consig: N propostas precisam de ação" no sino, com aviso no computador. Cada pessoa marca como visto. O alerta some quando sai do Novo Consig (na próxima busca do favorito). Superintendente e Master veem todos.
- **Pegue o favorito "★ Novo Consig" de novo** (Dados › Acumulado CNC ou nas abas novas) e substitua o antigo. Na primeira vez ele demora mais, porque abre cada consignado pago para ler quem digitou; depois guarda e fica rápido.

## "★ Novo Consig" por mês

- O favorito agora pergunta **o mês** (mm/aaaa; já vem o atual), como o "★ Enviar CNC". Ele lê, dia a dia, só as propostas **digitadas nesse mês** (o Novo Consig filtra pela data de digitação).
- Nos primeiros dias do mês, rode também o **mês anterior**: as digitadas no fim do mês anterior e pagas agora entram no mês do pagamento.
- Para fechar um mês que passou, rode no começo do mês seguinte e digite o mês anterior (ex.: 10/2026). Dá para ler até 3 meses para trás.
- **Pegue o favorito de novo** para usar a versão por mês.

## Seguros pelo Novo Consig

- O favorito **"★ Novo Consig"** também lê a aba **Seguro** do Novo Consig: os seguros **Bmg Med** e **Vida Familiar** digitados no mês escolhido, de todas as lojas, com quem digitou (CPF → nome; lojas Joy pelo CPF).
- Conferido com o fechamento de outubro do BI: bate loja por loja. **Digitado** = todas as propostas de seguro do mês; **Formalizado** = status "Aprovado".
- **Mês atual:** atualiza o Painel FAM + MED e a produção de cada dia, igual ao "Enviar exportação do BI".
- **Mês que passou:** grava como **fechamento** daquele mês (substitui o fechamento que estava lá).
- O upload do BI continua funcionando; vale o último que foi enviado.
- Na primeira vez demora mais (abre cada seguro para ler quem digitou); depois guarda e fica rápido. **Pegue o favorito de novo.**

## Novo Consig: um favorito para cada produto

- Ao gerar o favorito do Novo Consig, agora aparecem **5 botões** (todos com a mesma chave):
  - **★ Novo Consig**: tudo de uma vez (como antes).
  - **★ NC Super Conta**: só as Super Contas (Acumulado CNC, Número mágico, Digitadas do dia).
  - **★ NC Consignado INSS** e **★ NC Consignado Privado**: só esse produto (abas em Dados).
  - **★ NC Seguros**: só os seguros (parcial de Seguros).
- Os alertas são lidos das propostas do produto escolhido (no "tudo", de todas).
- Arraste para a barra só os que for usar. Gerar de novo invalida **todos** os favoritos do Novo Consig anteriores.

## Reconquista: "Viraram promessa" só do mês atual

- O quadro agora se chama **"Viraram promessa em <mês>"** e conta só as promessas do **mês atual** (não acumula mais de um mês para o outro). Clicar nele mostra só essas.
- Dia de cada promessa (o mesmo da lista do Excel): "Gerou promessa" = dia desse contato; promessa da checagem do BI = dia em que entrou; Promessa no DNA = dia do último contato (sem contato: data da promessa); inserção manual = dia da inserção.
- O Relatório › Reconquista continua pelo período escolhido (para ver meses anteriores).

## Novo Consig: documentos das propostas (antifraude)

- Os favoritos **"★ Novo Consig"**, **"★ NC Consignado INSS"** e **"★ NC Consignado Privado"** agora também baixam os **documentos** das propostas pagas (Documentos da proposta no Novo Consig: identidade frente e verso, selfie, termo de adesão, termo de autorização, laudo etc.) e guardam no Joy 360.
- Cada proposta é baixada **uma vez só** (o favorito pergunta ao Joy 360 quais faltam). Na primeira vez do mês demora mais (cerca de 5 segundos por proposta).
- Em **Dados › Consignado INSS / Consignado Privado**, a lista "Propostas pagas" tem a coluna **Documentos**: clique em "📎 N" para ver as imagens na hora (identidade, selfie) e abrir os PDFs e o Word.
- Os arquivos ficam na pasta **documentos/nc** (fechada para o navegador), com nome aleatório. Só superintendente e Master abrem, e **cada abertura fica registrada**. Nome e CPF do cliente não são enviados pelo favorito; os documentos em si contêm dados pessoais: trate como os demais documentos de clientes (LGPD).

## DNA: documentos das propostas (antifraude)

- Novo favorito **"★ DNA Documentos"** (Dados › Acumulado CNC). Ele roda no **Módulo de Vendas do DNA** (no DNA: Sistemas › Módulo Vendas, dnabmg.help.com.br), já logado.
- Ele pergunta **o mês**, pega no Joy 360 as propostas pagas do **Acumulado CNC** desse mês que ainda não têm documentos e, para cada uma, abre os **Anexos** (o mesmo da lupinha laranja: Documento de Identificação, CPF, Comprovante de Residência, Comprovante de Renda, Foto com documento em mãos etc.) e manda cada arquivo para o Joy 360.
- Cada proposta é baixada uma vez só. Se parar no meio (sessão do DNA expirou, internet), é só rodar de novo: ele continua de onde parou.
- Atualize o Acumulado CNC antes (o favorito usa a lista de pagas do Joy 360).
- O "★ Novo Consig" passou a baixar também os documentos das **Super Contas** pagas.
- **Acumulado CNC › Documentos das propostas**: lista as pagas do mês, com busca, e mostra quais já têm documentos ("📎 N"), quais não têm e quais ainda não foram baixadas. Clique em "📎 N" para ver as imagens e abrir os PDFs.
- Mesmas regras de segurança: pasta fechada, nome aleatório, só superintendente e Master abrem, cada abertura registrada.
- **Gere o favorito "★ DNA Documentos"** e, para as Super Contas, gere de novo os do Novo Consig.

## Dados › Documentos propostas

- Aba nova em **Dados**: **Documentos propostas**, separada em **CNC** (DNA + Super Contas do Novo Consig), **Consignado** (INSS), **Consignado Privado** e **Seguros**.
- Escolha o mês (atual ou até 3 para trás). Mostra quantas propostas têm documentos, quantas foram conferidas sem anexo e quantas ainda não foram baixadas, com busca e filtro.
- Clique em "📎 N" para ver as imagens e abrir os PDFs. Os botões **★ DNA Documentos** e **★ Novo Consig** geram os favoritos ali mesmo.
- **Seguros:** o favorito do Novo Consig agora também tenta baixar os documentos dos seguros aprovados. Se o Novo Consig não tiver documentos para o seguro, aparece "sem documentos".
- O botão "Documentos das propostas" do Acumulado CNC abre esta aba.

## Documentos de toda a Base DNA

- No favorito **"★ DNA Documentos"**, digite **BASE** (em vez do mês) para baixar os documentos de **todas as propostas da Base DNA** (Crédito na Conta, das mais novas para as mais antigas).
- Ele pergunta quantas propostas fazer na rodada (padrão 1000, cerca de 15 a 20 minutos; ele abre 3 propostas ao mesmo tempo). Tem um botão **Parar** no aviso do canto da tela. Na próxima vez, continua de onde parou. Se a sessão do DNA expirar, é só entrar de novo e rodar.
- Proposta que o DNA não abre mais (muito antiga, erro 404/500) fica marcada como conferida, sem documentos, para não tentar sempre.
- Em **Dados › Documentos propostas** aparece quanto já está guardado (arquivos, propostas e GB) e quantas propostas da Base DNA já foram conferidas.
- **Espaço na Hostinger:** a Base DNA tem cerca de 67 mil propostas. Com uns 3 a 4 arquivos e 0,5 a 1,5 MB por proposta, o total pode passar de **30 a 100 GB** e de **200 mil arquivos**. Confira no hPanel o espaço em disco e o limite de arquivos (inodes) do plano antes de rodar tudo; vá acompanhando o total na aba.

## Joy São Francisco no Acumulado CNC (pela digitação)

- Em São Francisco tudo é digitado no nome da supervisora (Kemilly), mas no relatório de **pagas** do BMG as propostas saem no nome de quem está em **São Fidélis (56002)**.
- Agora, para cada proposta paga de São Fidélis, o Joy 360 procura **quem digitou** (Digitadas do dia, o acompanhamento das digitadas dos últimos 30 dias e a Base DNA). Se foi a Kemilly, a proposta vai para a **Joy São Francisco** e sai de São Fidélis, no Acumulado CNC, no Número mágico, no Excel e nos meses fechados.
- Para não perder nenhuma, mantenha as **Digitadas do dia** em dia (a proposta precisa ter passado pelas Digitadas ou pela Base DNA).

## Número mágico: São Francisco e São Fidelis sem digitação manual

- Na visão **Lojas**, a Joy São Francisco não tem mais os 5 números digitados à mão: vem sozinha do Acumulado CNC (as propostas da Kemilly) e sai de São Fidelis.
- Na visão **Feras**, continua tudo à mão como antes (Valença, Barra do Piraí, Niterói, São Gonçalo, São Fidelis, São Francisco e Joy Campo Grande), **menos a Kamilly (São Francisco)**: ela digita com a senha da Kemilly, então tudo o que sai no nome da Kemilly no portal vai para a Kamilly, automático. A Kemilly e a Livia (São Fidelis) continuam à mão. O que tinha sido digitado para a Kamilly fica guardado, mas não é mais usado.
- O **×** ao lado do nome continua tirando a pessoa da visão Feras ("voltar" embaixo da tabela traz de volta).

## Novo Consig: favorito só de documentos (mês ou histórico)

- Ao gerar os favoritos do Novo Consig aparece um 6º botão: **★ NC Documentos**. Ele só baixa os documentos (não mexe na produção do mês, no Acumulado, nos Seguros nem nos alertas).
- Ele pergunta: digite o **mês** (mm/aaaa) ou **TUDO**.
  - **Mês:** baixa os documentos das propostas pagas de **Consignado INSS**, **Consignado Privado** e **Super Conta** desse mês e dos **seguros aprovados**.
  - **TUDO:** começa no mês atual e vai para trás, mês a mês, até achar 2 meses seguidos sem nenhuma proposta (até 3 anos). Pode levar horas: tem botão **Parar** e, na próxima vez, ele pula o que já foi baixado.
- As propostas pagas de Consignado INSS / Privado e os seguros desses meses também ficam guardados, para aparecerem em **Dados › Documentos propostas** (e nas abas Consignado INSS / Privado). A parcial de Seguros não muda.
- Mesmo cuidado com o espaço na Hostinger (ver "Documentos de toda a Base DNA").

## Seguros não têm documentos no Novo Consig

- Conferido no Novo Consig (04/11/2026): os seguros **Bmg Med** e **Vida Familiar** não têm documentos (a consulta de anexos dá erro para eles). O seguro prestamista ("Proteção Empréstimo Pessoal") usa os documentos do próprio empréstimo, que já são baixados com o Consignado.
- Por isso a aba **Documentos propostas** fica com **CNC**, **Consignado** e **Consignado Privado**, e os favoritos não tentam mais baixar documentos de seguros.
- Se o Novo Consig responder com erro ao listar os anexos de uma proposta, ela não é marcada como "sem documentos": o favorito tenta de novo na próxima vez.

## Indicação: esteira do ticket

- O ticket agora segue a esteira: **Na fila** → (pegou) **Pendente de digitação** → **Aguardando banco** → **Proposta paga** ou **Cancelada**.
- No topo da Indicação aparecem 5 quadros coloridos (cinza, azul, azul-violeta, verde e vermelho), com a quantidade e o valor (R$) dos contratos da Calculadora ligados aos tickets de cada etapa. Proposta paga e Cancelada contam o mês atual. Clique num quadro para ver só aqueles tickets.
- Quem atende (o Fera Consignado, e o coordenador para cima) move o ticket no próprio ticket: **→ Aguardando banco** (ou **← Pendente de digitação**), **Proposta paga** (antigo "Finalizar: concluída") e **Cancelada** (antigo "sem sucesso", com a justificativa). A mudança de etapa fica no histórico, e a devolutiva é opcional nela.
- Nomes novos em todo lugar: "Concluída" virou **Proposta paga**, "Sem sucesso" virou **Cancelada** e o cancelamento feito pela loja (antes de alguém pegar) aparece como **Cancelada pela loja**.
- Os tickets que já estavam em atendimento entram em **Pendente de digitação**.
