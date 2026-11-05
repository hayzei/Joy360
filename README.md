# Joy 360 · Central de Gestão e Performance

Sistema web da Joy! Loja de Crédito (franqueada BMG): agenda de retornos, Reconquista, Parcial, Calculadora, Indicação,
Dados (Acumulado CNC, Digitadas, Número mágico, Novo Consig, documentos das propostas) e mais.
PHP 8 + MySQL (Hostinger), uma página só (`index.html`) que conversa com `servidor.php`.

## Estrutura

| Caminho | O que é |
|---|---|
| `index.html` | A página publicada (gerada e minificada a partir de `fonte/app.html`) |
| `servidor.php` | A API (todas as ações do sistema) |
| `conexao.php` | Conexão com o banco e criação/atualização das tabelas |
| `.htaccess` | Proteções do Apache (bloqueia `config.php`, `dados/`, `documentos/` etc.) |
| `fonte/app.html` | O código-fonte da página (é aqui que se edita) |
| `ferramentas/` | O que gera o `index.html` (`npm run build`) |
| `docs/` | `LEIA-ME.md` (o que cada atualização mudou) e `PASSO-A-PASSO.md` (instalação) |

## Publicar uma atualização

Suba para a pasta do site na Hostinger (Gerenciador de arquivos, "Sobrescrever"): `index.html`, `servidor.php`, `conexao.php` e `.htaccess`.
As tabelas novas são criadas sozinhas no primeiro acesso.

## Gerar o index.html depois de editar `fonte/app.html`

```bash
npm install
npm run build
```

## Segurança

- **`config.php` e `instalar.php` nunca entram no Git** (estão no `.gitignore`): o `config.php` tem a senha do banco e do DNA.
- As pastas `dados/` e `documentos/` (bancos locais, documentos de clientes) também ficam fora.
- Mantenha este repositório **privado**.
