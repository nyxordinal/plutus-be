# Plutus BE

Backend API for Plutus, Nyxordinal's personal finance application.

## Stack

- PHP 8.2.35 or later (Composer requirement: `^8.2.35`)
- Laravel Lumen 8.3.4
- MySQL, with Redis used by the internal-client middleware and cache configuration
- JWT authentication (`php-open-source-saver/jwt-auth`)
- PHPUnit 9

The Docker image is based on `php:8.2.35-fpm-alpine`. The container starts the HTTP server on port `8001` and a queue listener.

## Requirements

For local development, install:

- PHP 8.2.35 or later with PDO MySQL and OpenSSL extensions
- Composer
- MySQL
- Redis (or configure another supported cache/queue backend)

## Local setup

1. Clone the repository and enter the project directory:

    ```sh
    git clone https://github.com/nyxordinal/plutus-be.git
    cd plutus-be
    ```

2. Create the environment file and install dependencies:

    ```sh
    cp .env.example .env
    composer install
    ```

3. Configure `.env` for your local database, Redis, mail transport, and application URL. Set `APP_KEY` and `JWT_SECRET`:

    ```sh
    php artisan key:generate
    php artisan jwt:secret
    ```

    Login also needs the matching encryption key material: set `RSA_PRIVATE_KEY` for v1 login and `AES_SECRET_KEY` for v2 login. The corresponding public RSA key belongs in the Plutus frontend configuration.

4. Create the database named in `DB_DATABASE`, then run migrations:

    ```sh
    php artisan migrate
    ```

    For local development only, `php artisan db:seed` creates a sample user and internal client. Do not use these seed records in production.

5. Start the development server:

    ```sh
    php artisan serve --host=127.0.0.1 --port=8000
    ```

The API is then available at `http://127.0.0.1:8000`.

## API routes

Public API v1 routes use the `/public/v1` prefix. Most endpoints require a JWT access token in `Authorization: Bearer <token>`.

| Area                            | Routes                                                                                                                                 |
| ------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| Status and login                | `GET /public/v1/`, `GET /public/v1/login-state`, `POST /public/v1/auth/login`                                                          |
| Registration and password reset | `POST /public/v1/auth/register`, `/forgot`, `/reset`                                                                                   |
| Current user and token          | `GET /public/v1/auth/me`, `GET /public/v1/auth/refresh`                                                                                |
| Home                            | `GET /public/v1/home/stat`                                                                                                             |
| Expenses                        | `GET` and `POST /public/v1/expense`, `PUT /public/v1/expense`, `GET /public/v1/expense/summary`, `POST /public/v1/expense/delete/bulk` |
| Expense drafts                  | `GET` and `PUT /public/v1/expense/draft`, `POST /public/v1/expense/draft/approve`, `POST /public/v1/expense/draft/deny`                |
| Income                          | `GET` and `POST /public/v1/income`, `PUT /public/v1/income`, `GET /public/v1/income/summary`, `POST /public/v1/income/delete/bulk`     |
| Settings                        | `GET` and `PUT /public/v1/setting`                                                                                                     |

Public API v2 currently provides `POST /public/v2/auth/login`.

The internal expense endpoint is `POST /internal/v1/expense`. It requires both `X-Client-Id` and `X-Client-Token` headers; client credentials are stored in the `clients` table.

## Tests

Run the PHPUnit suite with:

```sh
vendor/bin/phpunit
```

## Docker

Build the application image from the repository root:

```sh
docker build -t nyxordinal/plutus-be:<tag> .
```

Pass the application configuration at runtime. For example:

```sh
docker run -d \
  --name plutus-be \
  --env-file <runtime-env-file> \
  -p 8001:8001 \
  nyxordinal/plutus-be:<tag>
```

Make sure `DB_HOST` and `REDIS_HOST` in the runtime environment resolve from inside the container. For production, set `APP_ENV=production`, `APP_DEBUG=false`, and provide production-only secrets and credentials. Run database migrations as a deployment step:

```sh
docker exec plutus-be php artisan migrate --force
```

To publish an image, tag it for the registry and push it:

```sh
docker push nyxordinal/plutus-be:<tag>
```

## License

See [LICENSE](LICENSE).

## Aletheia SSO

The API supports Aletheia as a confidential OIDC client. The browser receives an HttpOnly session cookie. Existing users link their Plutus account by proving its password. Financial records, limits, currency and administrator flags remain in Plutus.

Before enabling SSO, back up MySQL and check for duplicate emails. The unique email migration will fail if duplicates exist. Resolve duplicates deliberately without losing financial records. Apply the migrations with the normal deployment procedure.

```sh
php artisan migrate --force
```

Create a public application and confidential client in Aletheia. Replace the example API origin with the actual public origin. PUBLIC admits every verified active Aletheia account without individual grants.

```powershell
go run ./cmd/aletheia access create plutus "Plutus" PUBLIC
go run ./cmd/aletheia access client plutus plutus-web confidential "openid,email" "https://plutus-api.example.org/api/auth/callback"
```

Configure the Plutus API through Vault.

```dotenv
ALETHEIA_ISSUER=https://auth.nyxordinal.dev
ALETHEIA_CLIENT_ID=plutus-web
ALETHEIA_CLIENT_SECRET=<client-secret>
API_ORIGIN=https://plutus-api.example.org
FRONTEND_ORIGIN=https://plutus.example.org
```

Route `/api/auth/*` and the existing `/public/*` paths to the API through Janus. The frontend and API must be same-site for the session cookie. Set `NEXT_PUBLIC_ALETHEIA_ENABLED=true` and `NEXT_PUBLIC_ALETHEIA_API_ORIGIN` to the public API origin when building the frontend. Keep `NEXT_PUBLIC_API_V1` pointing to the existing API base.

PHP session files must be private and writable by the API process. Sessions are local to the container. Restarts may require a new sign-in, and multiple replicas require shared session storage with locking. Rate-limit sign-in and account linking at the gateway. Keep the internal expense client authentication separate.

Verify existing and new account linking, financial data isolation, admin permissions, maintenance mode, internal expense ingestion, logout and grant revocation before rollout. Disable the SSO variables and rebuild the frontend to return to local login if rollback is needed. Keep the identity link table and financial records intact.

New SSO-only profiles receive an unknown random local password. A rollback to local login requires a password reset for those profiles. Existing linked accounts retain their original password hashes.

### Android sessions

Set `ALETHEIA_MOBILE_CLIENT_ID=plutus-android` to enable the separate mobile endpoints. Apply the mobile session migration and register the public client with its exact HTTPS App Link redirect URI. See the [Plutus App setup](../plutusapp/README.md) for Android signing and App Links configuration.

Route `/api/mobile/*` to the Plutus API through Janus. The frontend provides a safe fallback page for the Android callback when App Links are unavailable.

The app exchanges a nonce-bound ID token and access token for an opaque Plutus session. Protected requests send the session in `Authorization: Mobile …` and the current Aletheia access token in `X-Aletheia-Access-Token`. The API validates the client ID, subject, expiry and current UserInfo eligibility. Configure gateway rate limits on the mobile endpoints and redact both headers from logs.
