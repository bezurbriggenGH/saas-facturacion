# SaaS de facturación multi-tenant

API REST para que varias empresas facturen a sus clientes desde una misma plataforma: cada empresa
ve solo sus datos, sus usuarios tienen roles con permisos distintos y las facturas se cobran con
**Mercado Pago**, que confirma cada pago por **webhook**.

Hecho con **Laravel 13** (PHP 8.3), **Sanctum** para la autenticación por token y **SQLite** en
desarrollo. Funciona igual con MySQL o PostgreSQL.

## Qué resuelve

| Tema | Cómo |
|---|---|
| **Multi-tenant** | Una sola base de datos, con `tenant_id` en cada tabla. Un *global scope* limita todas las consultas a la empresa del usuario. Si no hay empresa activa, no devuelve nada: falla cerrado. Un id de otra empresa responde 404. |
| **Roles (RBAC)** | `admin`, `contador` y `vendedor`. Cada ruta pide un permiso (`invoices.void`, `reports.view`…), nunca un rol. Los permisos de cada rol están en `App\Enums\Role`. |
| **Facturación** | Borrador → emitida → pagada o anulada. Numeración correlativa por empresa, IVA por renglón (0 / 10,5 / 21 / 27 %) y validación de CUIT con dígito verificador. |
| **Dinero sin errores** | Los importes se guardan en **centavos (enteros)** y se calculan con `bcmath`. Nada de `float`. |
| **Cobros con Mercado Pago** | Cada empresa carga sus credenciales, que se guardan **encriptadas**. La API genera el link de pago (Checkout Pro) y recibe la confirmación por webhook. |
| **Webhooks seguros** | Firma HMAC-SHA256 (`x-signature`) verificada con la clave de cada empresa. No se confía en el cuerpo: el pago se consulta a la API de Mercado Pago. Es **idempotente**: una notificación repetida se procesa una sola vez. Si el monto no coincide, la factura no se marca como pagada. |
| **Trazabilidad** | Registro de auditoría de cada acción sobre una factura: quién, qué, cuándo y por qué. |
| **Reportes** | Ventas por mes (cobrado y pendiente) e IVA débito fiscal por alícuota. |

## Instalación

Requisitos: PHP 8.3 o superior (con `bcmath`, `pdo_sqlite` y `zip`) y Composer.

```bash
git clone https://github.com/bezurbriggenGH/saas-facturacion.git
cd saas-facturacion
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

La API queda en `http://localhost:8000/api`. Los datos de ejemplo (`--seed`) crean dos empresas
(`norte` y `sur`) con un usuario por rol: `admin@norte.test`, `contador@norte.test`,
`vendedor@norte.test`, y lo mismo con `sur`. Son datos de prueba para usar en tu compu, y la
contraseña de todos es `password`.

## Tests

```bash
php artisan test
```

41 tests que cubren:
- **aislamiento entre empresas**: listar, ver, modificar, facturar a clientes ajenos y usuarios;
- **permisos de cada rol**;
- **cálculo del IVA y redondeos**;
- **ciclo de vida de la factura** y la auditoría;
- **webhook de Mercado Pago**: firma inválida, pago aprobado, notificación duplicada, monto distinto, pago pendiente, factura de otra empresa y errores de la API que tienen que reintentarse;
- **credenciales encriptadas**.

La integración con Mercado Pago se prueba con respuestas simuladas (`Http::fake`), sin hacer
llamadas reales.

GitHub Actions corre los tests y el control de estilo (Pint) en cada push.

## Ejemplo de uso

```bash
# 1. Ingresar
curl -X POST localhost:8000/api/login -H "Accept: application/json" \
  -d "email=vendedor@norte.test" -d "password=password"
# → {"token": "1|abc..."}

# 2. Crear una factura en borrador
curl -X POST localhost:8000/api/invoices -H "Authorization: Bearer 1|abc..." \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"customer_id": 1, "items": [{"description": "Servicio", "quantity": 1, "unit_price": "1000", "tax_rate": "21"}]}'

# 3. Emitirla y generar el link de pago
curl -X POST localhost:8000/api/invoices/7/issue -H "Authorization: Bearer 1|abc..." -H "Accept: application/json"
curl -X POST localhost:8000/api/invoices/7/checkout -H "Authorization: Bearer 1|abc..." -H "Accept: application/json"
```

Sin una cuenta de Mercado Pago (`PAYMENTS_DRIVER=fake`), el pago se simula con:

```bash
php artisan pagos:simular <uuid-de-la-factura>
```

## Endpoints

| Método | Ruta | Permiso |
|---|---|---|
| POST | `/api/register` · `/api/login` | público |
| POST | `/api/webhooks/mercadopago/{empresa}` | firma de Mercado Pago |
| GET | `/api/me` · POST `/api/logout` | con sesión |
| GET / POST | `/api/users` | `users.manage` |
| PUT | `/api/settings/payments` | `settings.manage` |
| GET | `/api/customers` · `/api/customers/{id}` | `customers.view` |
| POST / PUT / DELETE | `/api/customers` · `/api/customers/{id}` | `customers.manage` |
| GET | `/api/invoices` · `/api/invoices/{id}` · `/api/invoices/{id}/audit` | `invoices.view` |
| POST / PUT | `/api/invoices` · `/api/invoices/{id}` (borrador) | `invoices.create` |
| POST | `/api/invoices/{id}/issue` | `invoices.issue` |
| POST | `/api/invoices/{id}/void` | `invoices.void` |
| POST | `/api/invoices/{id}/checkout` | `invoices.charge` |
| GET | `/api/reports/sales?from=&to=` | `reports.view` |

## Conectar Mercado Pago (modo de prueba)

1. Crear una cuenta en Mercado Pago Developers y una aplicación. Copiar el **Access Token de prueba**.
2. En la aplicación, configurar **Webhooks**, evento *Pagos*, con la URL que devuelve
   `PUT /api/settings/payments`. Copiar la **clave secreta**.
3. Guardar las dos con `PUT /api/settings/payments` y poner `PAYMENTS_DRIVER=mercadopago` en `.env`.

Para recibir webhooks en tu compu, Mercado Pago tiene que poder llegar a tu `localhost`: usá un
túnel como `ngrok http 8000`.

## Estructura

```
app/
  Tenancy/          empresa activa, filtro global por empresa y trait BelongsToTenant
  Enums/            Role (permisos de cada rol), Permission, InvoiceStatus, TaxCondition
  Services/         InvoiceService (reglas de negocio), InvoiceCalculator (IVA), AuditLogger
  Payments/         interfaz PaymentGateway, Mercado Pago, pasarela simulada y manejo del webhook
  Http/Controllers/ API
  Support/          Money (centavos), Cuit (dígito verificador)
tests/              Unit (cálculos, CUIT) y Feature (API completa)
```

## Pendiente

- Facturación electrónica con ARCA (ex AFIP): CAE y tipos de comprobante A/B/C.
- Notas de crédito para anular facturas pagadas.
- Frontend con Next.js.
- Despliegue sin interrupciones (zero-downtime) en un servidor real.
