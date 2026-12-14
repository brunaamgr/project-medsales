# Deploy em produção na ValueHost (cPanel)

> Passo a passo do primeiro deploy e das atualizações. Pré-requisitos de infraestrutura em `valuehost.md` e DNS em `dns-subdominios.md`.
> Deploy em produção só com autorização explícita da PO (CLAUDE.md). Sem dados reais de pacientes antes da importação autorizada e do MFA (A04).

> **Na ValueHost (07/12/2026):** servidor CloudLinux. O PHP do terminal é 7.4; usar sempre `/opt/alt/php83/usr/bin/php` (o alias `php` no `~/.bashrc` aponta para ele) e definir 8.3 em "Selecionar versão do PHP". Repositório clonado pelo cPanel (Controle de Versão Git, deploy key só leitura) em `~/repositories/project-medsales`. Banco MariaDB 10.11 (migrations rodaram sem ajuste). O AutoSSL falha para `medsalesbr.com` e os nomes `mail.`/`cpanel.`/etc. porque apontam para o Squarespace/Google: esperado.

## 0. Antes de começar

- [ ] IP do servidor anotado (cPanel → painel lateral "Endereço IP compartilhado").
- [ ] SSH ligado (cPanel → "Acesso SSH"/"Terminal").
- [ ] PHP 8.3 no MultiPHP Manager para os subdomínios e extensões: `pdo_mysql`, `mbstring`, `openssl`, `intl`, `bcmath`, `fileinfo`, `curl`, `zip`, `gd`, `sodium`.
- [ ] Argon2id no PHP (o sistema usa `HASH_DRIVER=argon2id`). No terminal:
  ```bash
  php -r 'var_dump(defined("PASSWORD_ARGON2ID"));'   # precisa ser bool(true)
  ```
  Se der `false`, pedir à ValueHost o PHP 8.3 com argon2/sodium. Não trocar para bcrypt sem decisão (ADR).
- [ ] `php -v` no terminal mostra 8.3. Se mostrar outra versão, usar o binário do cPanel: `/opt/cpanel/ea-php83/root/usr/bin/php` no lugar de `php` em todos os comandos e no cron.

## 1. Subdomínios e DNS

O sistema responde por subdomínio: um para a plataforma e um por cliente.

| Uso | Subdomínio | Document root |
|---|---|---|
| Plataforma (MedSales) | `admin.medsalesbr.com` | `/home/<usuario>/repositories/project-medsales/public` |
| Cliente Mychelle | `mychelleamaral.medsalesbr.com` | `/home/<usuario>/repositories/project-medsales/public` |
| Cliente Pinhabel | `pinhabel.medsalesbr.com` | `/home/<usuario>/repositories/project-medsales/public` |

1. cPanel → **Domínios** → criar cada subdomínio, todos com o mesmo document root `repositories/project-medsales/public` (desmarcar "compartilhar raiz com public_html").
2. No DNS do Squarespace/Google: registro **A** de cada nome (`admin`, `mychelleamaral`, `pinhabel`) → IP do servidor, TTL 30 min.
   - **Não mexer** em `@`, `www`, MX, SPF, DKIM nem nos registros da Vercel (`gestaodramychelle`, `gestaopinhabel`, `operacaopinhabel` etc.): os sistemas antigos continuam no ar até a virada.
3. Depois da propagação: cPanel → **SSL/TLS Status** → **Run AutoSSL**. Conferir cadeado em cada endereço.
4. **Cliente novo, nesta ordem:**
   1. Registro A no Squarespace (`<subdominio>` → IP do servidor).
   2. Esperar o nome responder (`nslookup <subdominio>.medsalesbr.com 8.8.8.8` mostra o IP).
   3. Só então criar o subdomínio no cPanel. O AutoSSL roda na criação e emite o certificado se o DNS já estiver valendo.
   4. Conferir em SSL/TLS Status ("AutoSSL Domain Validated") e ligar o Force HTTPS Redirect.
   5. Cadastrar o cliente na plataforma.

   Na ValueHost a tela SSL/TLS Status não tem o botão "Run AutoSSL". Se o subdomínio for criado antes do DNS, o certificado fica autoassinado até a próxima rodada automática (até ~24 h) ou até o suporte rodar o AutoSSL. Sem certificado válido o login dá erro 419: o cookie de sessão é `__Host-` e só vai por HTTPS.

## 2. Banco de dados

cPanel → **Bancos de dados MySQL**:
1. Criar o banco (ex.: `<usuario>_medsales`).
2. Criar um usuário com senha forte (gerador do cPanel; guardar no gerenciador de senhas).
3. Adicionar o usuário ao banco com **todos os privilégios** daquele banco (só dele).

## 3. Código

No terminal do cPanel (ou SSH), na pasta home — **fora** do `public_html`:

```bash
cd ~
git clone https://github.com/brunaamgr/project-medsales.git medsales
cd medsales
```

O repositório é privado: usar uma **deploy key** só de leitura (cPanel → SSH Access → gerar chave; GitHub → repositório → Settings → Deploy keys) e clonar por `git@github.com:brunaamgr/project-medsales.git`. Não salvar token pessoal no servidor.

Dependências PHP, sem as de desenvolvimento:

```bash
composer install --no-dev --optimize-autoloader --no-interaction
```

Se `composer` não existir: `php -r "copy('https://getcomposer.org/installer','composer-setup.php');" && php composer-setup.php && php composer.phar install --no-dev --optimize-autoloader`.

### Telas (public/build)

`public/build` não vai para o GitHub. Gerar no computador e enviar:

```powershell
npm ci
npm run build
```

Compactar a pasta `public/build` e enviar pelo **Gerenciador de arquivos** do cPanel para `repositories/project-medsales/public/`, extraindo lá (fica `public/build/manifest.json`). Repetir a cada atualização que mexa em telas (`resources/`).

## 4. Arquivo .env

```bash
cp .env.example .env
chmod 600 .env
```

Editar o `.env` (Gerenciador de arquivos → editar) com:

```dotenv
APP_NAME=MedSales
APP_ENV=production
APP_DEBUG=false
APP_URL=https://admin.medsalesbr.com
# Sem porta: os links dos clientes (endereço, convite, primeiro acesso) copiam esquema e porta do APP_URL. Com :8000 todos quebram.

TENANCY_BASE_DOMAIN=medsalesbr.com
PLATFORM_HOST=admin.medsalesbr.com

LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=<usuario>_medsales
DB_USERNAME=<usuario>_medsales
DB_PASSWORD=<senha do passo 2>

SESSION_COOKIE=__Host-medsales_session
SESSION_SECURE_COOKIE=true

MAIL_MAILER=smtp
MAIL_HOST=<servidor SMTP>
MAIL_PORT=587
MAIL_USERNAME=<conta de envio>
MAIL_PASSWORD=<senha de app>
MAIL_FROM_ADDRESS=nao-responda@medsalesbr.com
```

O resto fica como no exemplo (`SESSION_DRIVER`, `CACHE_STORE` e `QUEUE_CONNECTION` = `database`; sem Redis).
E-mail é usado em convites e "Esqueci minha senha". Com Google Workspace: `smtp.gmail.com`, porta 587, com senha de app.

Gerar a chave **uma única vez** (trocar depois invalida dados cifrados, como CPF e respostas da pré-anamnese):

```bash
php artisan key:generate --force
```

Guardar uma cópia do `APP_KEY` no gerenciador de senhas. Sem ela, os dados cifrados não voltam de um backup.

## 5. Banco, acessos e caches

```bash
php artisan migrate --force
php artisan db:seed --force          # só o catálogo de acesso (access:sync); NUNCA o DemoSeeder
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
chmod -R 775 storage bootstrap/cache
```

Não é preciso `storage:link`: os arquivos ficam no disco privado.

## 6. Cron (agendador)

cPanel → **Trabalhos Cron** → a cada minuto:

```text
* * * * * cd /home/<usuario>/repositories/project-medsales && /opt/alt/php83/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

(Usar o binário `ea-php83` se o `php -v` do passo 0 não for 8.3.) Roda reenvio ao Google Agenda a cada 5 min e a limpeza de anexos da pré-anamnese às 03:30. Nada fica rodando em segundo plano; não há fila para processar.

## 7. Primeiro acesso

```bash
php artisan platform:admin <seu-email> --name="<seu nome>"   # pede a senha (mínimo 12)
```

1. Entrar em `https://admin.medsalesbr.com`.
2. Cadastrar os clientes (subdomínio igual ao criado no cPanel), liberar módulos e submódulos.
3. Dar à equipe MedSales o acesso de suporte nos clientes:
   ```bash
   php artisan platform:acesso-suporte
   ```
4. Perguntas da pré-anamnese da Mychelle:
   ```bash
   php artisan operacao:preanamnese-importar mychelleamaral docs/plano/legado-fonte/mychelle-preanamnese/perguntas.json
   ```

## 8. Conferência

- `https://admin.medsalesbr.com` e `https://<cliente>.medsalesbr.com/login` abrem com cadeado.
- `https://<cliente>.medsalesbr.com/.env` dá 404 (document root certo).
- Erro de propósito (endereço inexistente) mostra a página de erro, sem detalhes técnicos (`APP_DEBUG=false`).
- `storage/logs/` sem erros depois de navegar.
- Cron: em cPanel → Trabalhos Cron, sem e-mails de erro; `php artisan schedule:list` mostra as tarefas.

## 9. Atualizações (cada nova versão)

```bash
cd ~/repositories/project-medsales
php artisan down
git pull
composer install --no-dev --optimize-autoloader --no-interaction
# enviar public/build novo, se mudou alguma tela
php artisan migrate --force
php artisan access:sync
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
php artisan up
```

Antes de cada atualização: backup do banco (cPanel → Backup ou phpMyAdmin → Exportar).

## 10. Virada dos clientes (depois)

Os sistemas antigos na Vercel continuam valendo até:
1. a importação autorizada dos dados (Supabase → MedSales) ser feita e conferida;
2. o MFA (A04) estar pronto;
3. a PO autorizar a virada de cada cliente.

Só então trocar os links das clientes (ou redirecionar os domínios antigos).
