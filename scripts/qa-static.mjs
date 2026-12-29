#!/usr/bin/env node

import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, extname, join, resolve } from 'node:path';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const strict = process.argv.includes('--strict');
const json = process.argv.includes('--json');
const runFrontend = process.argv.includes('--run-frontend');
const results = [];

function add(id, status, detail, required = true) {
  results.push({ id, status, detail, required });
}

function file(path) {
  return join(root, path);
}

function read(path) {
  return readFileSync(file(path), 'utf8');
}

function command(name, args, cwd = root) {
  const result = spawnSync(name, args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });

  return {
    ok: result.status === 0,
    output: `${result.stdout ?? ''}${result.stderr ?? ''}`.trim(),
    status: result.status,
  };
}

function requiredFiles() {
  const paths = [
    'AGENTS.md', 'docs/README.md', 'docs/roadmap.md', 'docs/backlog.md', 'docs/qualidade/README.md', 'docs/qa/README.md',
    'docs/api/openapi.yaml', 'api/composer.json', 'api/composer.lock', 'admin/package-lock.json', 'tv/package-lock.json',
    'api/routes/api.php', 'api/tests/Feature/SecurityBoundaryTest.php', 'api/app/Http/Middleware/SecurityHeaders.php', 'api/config/security.php', 'scripts/qa-static.mjs',
  ];
  const missing = paths.filter(path => !existsSync(file(path)));
  add('QA-STATIC-01', missing.length ? 'FAIL' : 'PASS', missing.length ? `Arquivos ausentes: ${missing.join(', ')}` : `${paths.length} arquivos obrigatórios encontrados.`);
}

function envAndSecrets() {
  const tracked = command('git', ['ls-files']).output.split('\n').filter(Boolean);
  const trackedEnv = tracked.filter(path => /(^|\/)\.env(?:$|\.)/.test(path) && !path.endsWith('.env.example'));
  add('QA-STATIC-02', trackedEnv.length ? 'FAIL' : 'PASS', trackedEnv.length ? `Arquivo de ambiente real versionado: ${trackedEnv.join(', ')}` : 'Nenhum .env real versionado.');

  const example = read('api/.env.example');
  const nonEmptySecrets = example.split('\n').filter(line => /^(APP_KEY|DB_PASSWORD|MP_|MERCADO|AWS_|MAIL_PASSWORD)=/.test(line) && !/=$/.test(line));
  add('QA-STATIC-03', nonEmptySecrets.length ? 'FAIL' : 'PASS', nonEmptySecrets.length ? `Valores sensíveis no exemplo: ${nonEmptySecrets.join(', ')}` : 'Exemplos de ambiente não contêm valores sensíveis preenchidos.');

  const textExtensions = new Set(['.php', '.ts', '.tsx', '.js', '.mjs', '.json', '.yaml', '.yml', '.md', '.css', '.xml']);
  const suspicious = [];
  for (const path of tracked.filter(path => textExtensions.has(extname(path)))) {
    if (path === 'scripts/qa-static.mjs') continue;
    if (path.endsWith('composer.lock') || path.endsWith('package-lock.json') || path.endsWith('phpunit.xml')) continue;
    const content = read(path);
    if (/-----BEGIN (?:RSA|EC|OPENSSH|PRIVATE) KEY-----/.test(content) || /(?:ghp_|github_pat_|sk_live_|AKIA[0-9A-Z]{16})/.test(content)) {
      suspicious.push(path);
    }
  }
  add('QA-STATIC-04', suspicious.length ? 'FAIL' : 'PASS', suspicious.length ? `Padrão de segredo encontrado em: ${suspicious.join(', ')}` : 'Nenhum padrão de chave privada/token conhecido encontrado.');
}

function authBoundaries() {
  const routes = read('api/routes/api.php');
  const authStart = routes.indexOf("Route::middleware(['auth:web'");
  const playerStart = routes.indexOf("Route::middleware(['tv.credential'");
  const publicSegment = authStart > -1 ? routes.slice(0, authStart) : '';
  const publicRoutes = [...publicSegment.matchAll(/Route::(?:get|post|put|patch|delete)\('([^']+)'/g)].map(match => match[1]);
  const allowedPublic = new Set([
    'health', 'webhooks/mercadopago', 'player/pairings', 'player/pairings/{publicId}', 'player/pairings/{publicId}/claim',
    'player/pairings/{publicId}/cancel', 'player/media/{id}/download', 'auth/forgot-password', 'auth/reset-password',
  ]);
  const unexpected = publicRoutes.filter(path => !allowedPublic.has(path));
  const ok = authStart > -1 && playerStart > authStart && routes.includes("Route::middleware(['tv.credential', 'throttle:tv-runtime'])") && unexpected.length === 0;
  add('QA-STATIC-05', ok ? 'PASS' : 'FAIL', ok ? 'Rotas humanas estão dentro do grupo stateful; player está separado por credencial; superfície pública conferida.' : `Falha de fronteira: authStart=${authStart}, playerStart=${playerStart}, públicas inesperadas=${unexpected.join(', ')}`);

  const adminHttp = read('admin/src/http.ts');
  const adminSource = command('git', ['grep', '-n', 'Authorization', '--', 'admin/src']).output;
  add('QA-STATIC-06', adminHttp.includes("credentials: 'same-origin'") && adminHttp.includes('/sanctum/csrf-cookie') && !adminSource ? 'PASS' : 'FAIL', adminSource ? 'Admin contém Authorization; painel humano não deve usar bearer.' : 'Admin usa sessão same-origin + CSRF e não possui bearer token.');

  const tvDevice = read('tv/src/device.ts');
  add('QA-STATIC-07', tvDevice.includes("credentials: 'omit'") && tvDevice.includes("Authorization") ? 'PASS' : 'FAIL', 'Player deve usar credencial própria, sem transportar sessão humana.');

  const bootstrap = read('api/bootstrap/app.php');
  const securityHeaders = read('api/app/Http/Middleware/SecurityHeaders.php');
  const cors = read('api/config/cors.php');
  const headersOk = bootstrap.includes('SecurityHeaders::class')
    && securityHeaders.includes("X-Content-Type-Options")
    && securityHeaders.includes("Strict-Transport-Security")
    && securityHeaders.includes("Content-Security-Policy")
    && cors.includes("'allowed_origins' => []")
    && cors.includes("'supports_credentials' => true");
  add('QA-STATIC-14', headersOk ? 'PASS' : 'FAIL', headersOk ? 'Headers de segurança estão registrados; HSTS só depende de HTTPS e CORS não usa wildcard com cookies.' : 'Revisar headers globais, HSTS condicional e CORS restrito.');

  const mediaService = read('api/app/Services/MediaService.php');
  const uploadHardening = mediaService.includes('getMimeType()')
    && !mediaService.includes('getClientMimeType()')
    && mediaService.includes('MIME_EXTENSIONS')
    && mediaService.includes('is_int($bytes) && $bytes > 0');
  add('QA-STATIC-15', uploadHardening ? 'PASS' : 'FAIL', uploadHardening ? 'Upload usa MIME detectado no servidor, arquivo não vazio e extensão canônica por MIME.' : 'Upload ainda aceita MIME/extensão controlados pelo cliente ou arquivo vazio.');
}

function contractAndDocs() {
  const openapi = read('docs/api/openapi.yaml');
  const docs = [read('docs/roadmap.md'), read('docs/backlog.md'), read('docs/qualidade/README.md')].join('\n');
  const openapiOk = /^info:\s*$/m.test(openapi) && openapi.includes('openapi: 3.1.0');
  add('QA-STATIC-08', openapiOk ? 'PASS' : 'FAIL', openapiOk ? 'OpenAPI 3.1 encontrado.' : 'OpenAPI ausente ou sem versão 3.1.');
  add('QA-STATIC-09', docs.includes('BL-QA-01') && docs.includes('BL-QA-08') && docs.includes('QA-01–08') ? 'PASS' : 'FAIL', 'Backlog e DoD precisam manter os oito gates de homologação.');

  const routeSource = read('api/routes/api.php');
  const noHumanJwt = !routeSource.includes("auth:sanctum");
  add('QA-STATIC-10', noHumanJwt ? 'PASS' : 'FAIL', noHumanJwt ? 'Nenhuma rota humana foi trocada silenciosamente para bearer/Sanctum guard.' : 'Revisar autenticação humana antes da homologação.');
}

function moneyAndBillingHardening() {
  const reconciliation = read('api/app/Services/PaymentReconciliation.php');
  const subscription = read('api/app/Services/SubscriptionService.php');
  const strictProviderMatch = reconciliation.includes('$amountCents !== null') && reconciliation.includes('$currency !== null') && reconciliation.includes("'amount_mismatch'");
  const clientLock = subscription.includes('lockForUpdate()') && subscription.includes('Client::with(\'billingProfile\')');
  add('QA-STATIC-11', strictProviderMatch ? 'PASS' : 'FAIL', strictProviderMatch ? 'Pagamento só confirma com valor e moeda presentes e iguais à fatura.' : 'Reconciliação ainda aceita payload incompleto; bloquear confirmação.');
  add('QA-STATIC-12', clientLock ? 'PASS' : 'FAIL', clientLock ? 'Criação de assinatura serializa o cliente para reduzir corrida de assinatura ativa.' : 'Criação de assinatura sem lock de cliente detectado.');
}

function yamlValidation() {
  const python = command('python3', ['-c', "import yaml; from pathlib import Path; d=yaml.safe_load(Path('docs/api/openapi.yaml').read_text()); print(f'{len(d.get(\"paths\", {}))} paths / {len(d.get(\"components\", {}).get(\"schemas\", {}))} schemas')"]);
  if (!python.ok) {
    add('QA-STATIC-13', 'BLOCKED', 'PyYAML não está disponível para validar o contrato OpenAPI.', false);
    return;
  }
  add('QA-STATIC-13', 'PASS', `OpenAPI parseado: ${python.output}`);
}

function frontendChecks() {
  if (!runFrontend) {
    add('QA-STATIC-16', 'BLOCKED', 'Testes/builds de frontend não foram solicitados; use --run-frontend.', false);
    return;
  }
  for (const app of ['admin', 'tv']) {
    const test = command('npm', ['test'], file(app));
    add(`QA-FRONT-${app}-TEST`, test.ok ? 'PASS' : 'FAIL', test.ok ? `${app}: npm test aprovado.` : `${app}: npm test falhou.\n${test.output}`);
    const build = command('npm', ['run', 'build'], file(app));
    add(`QA-FRONT-${app}-BUILD`, build.ok ? 'PASS' : 'FAIL', build.ok ? `${app}: npm run build aprovado.` : `${app}: npm run build falhou.\n${build.output}`);
  }
}

function runtimePrerequisites() {
  const php = command('php', ['-v']);
  const composer = command('composer', ['--version']);
  const mysql = command('mysql', ['--version']);
  add('QA-RUNTIME-PHP', php.ok && composer.ok ? 'PASS' : 'BLOCKED', php.ok && composer.ok ? 'PHP e Composer disponíveis para executar a suíte API.' : 'PHP e/ou Composer não estão disponíveis; PHPUnit/Pint/route:list não podem ser executados.', false);
  add('QA-RUNTIME-MYSQL', mysql.ok ? 'PASS' : 'BLOCKED', mysql.ok ? 'Cliente MySQL disponível; ainda é necessário validar conexão/isolamento.' : 'Cliente MySQL não está disponível; constraints, locks e concorrência não foram homologados.', false);
}

requiredFiles();
envAndSecrets();
authBoundaries();
contractAndDocs();
moneyAndBillingHardening();
yamlValidation();
frontendChecks();
runtimePrerequisites();

const failures = results.filter(result => result.status === 'FAIL');
const blocked = results.filter(result => result.status === 'BLOCKED');
const summary = { pass: results.filter(result => result.status === 'PASS').length, fail: failures.length, blocked: blocked.length, total: results.length };
const exitCode = failures.length || (strict && blocked.length) ? 1 : 0;

if (json) {
  console.log(JSON.stringify({ summary, results }, null, 2));
} else {
  for (const result of results) console.log(`[${result.status}] ${result.id}: ${result.detail}`);
  console.log(`\nResumo: ${summary.pass} pass, ${summary.fail} fail, ${summary.blocked} bloqueado(s).`);
  if (strict && blocked.length) console.log('Modo strict: gates bloqueados também causam falha.');
}

process.exitCode = exitCode;
