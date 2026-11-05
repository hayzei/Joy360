// Gera o index.html (minificado) a partir de fonte/app.html.
// Uso: npm install && npm run build
import { transformSync } from 'esbuild';
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = join(dirname(fileURLToPath(import.meta.url)), '..');
let s = readFileSync(join(raiz, 'fonte/app.html'), 'utf8');
if (!s.includes('const MODO_DEMONSTRACAO = false;')) throw new Error('fonte/app.html precisa estar com MODO_DEMONSTRACAO = false');
s = s.replace(/<link rel="preconnect"[^>]*>\n/g, '').replace(/<link rel="stylesheet" href="https:\/\/fonts\.googleapis[^>]*>\n/g, '');
s = s.replace(/<style>([\s\S]*?)<\/style>/, (m, c) => '<style>' + transformSync(c, { loader: 'css', minify: true, charset: 'utf8' }).code.trim() + '</style>');
s = s.replace(/<script>([\s\S]*?)<\/script>/, (m, c) => '<script>' + transformSync(c, { loader: 'js', minify: true, charset: 'utf8', target: 'es2020' }).code.trim().replace(/�/g, '\\uFFFD') + '</script>');
const out = readFileSync(join(raiz, 'ferramentas/head.html'), 'utf8') + s.trim() + '\n</body>\n</html>\n';
writeFileSync(join(raiz, 'index.html'), out);
console.log('index.html gerado:', out.length, 'bytes');
