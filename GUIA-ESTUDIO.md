# Guía de estudio del proyecto

Esta guía es para entender el proyecto a fondo y poder explicarlo en una entrevista. Cada tema
tiene tres partes: **qué es**, **dónde está en el código** y **qué te pueden preguntar**, con
respuestas cortas.

Recomendación: leé cada tema con el archivo abierto. Después rompé algo a propósito y corré
`php artisan test` para ver qué test falla. Así se aprende de verdad.

---

## 1. Laravel en 5 minutos

- **Rutas** (`routes/api.php`): conectan una URL con un método de un controlador.
- **Controladores** (`app/Http/Controllers`): reciben la petición, validan los datos y llaman a los servicios.
- **Servicios** (`app/Services`): tienen las reglas de negocio. Los controladores quedan cortos.
- **Modelos Eloquent** (`app/Models`): cada clase representa una tabla. `Invoice::find(5)` busca la factura 5.
- **Migraciones** (`database/migrations`): crean las tablas con código, así la base se puede rearmar en cualquier compu.
- **Middleware**: código que corre antes del controlador, por ejemplo para verificar el token o fijar la empresa.
- **Inyección de dependencias**: si un método pide `InvoiceService $invoices`, Laravel lo crea y se lo pasa solo.

Comandos que vas a usar: `php artisan migrate`, `php artisan test`, `php artisan route:list`, `php artisan tinker`.

---

## 2. Multi-tenant

**Qué es.** Una sola aplicación y una sola base de datos que usan muchas empresas (tenants). Cada
empresa tiene que ver **solo** sus datos.

**Las tres formas de hacerlo:**
1. **Base compartida con `tenant_id`**, que es la de este proyecto: simple y barata, pero un olvido puede mezclar datos.
2. **Un esquema por empresa** (PostgreSQL): más aislamiento, migraciones más complejas.
3. **Una base por empresa**: el máximo aislamiento, pero mucho más caro de operar.

**Dónde está en el código:**
- `app/Tenancy/CurrentTenant.php`: guarda qué empresa está activa en esta petición.
- `app/Http/Middleware/SetCurrentTenant.php`: la fija a partir del usuario logueado.
- `app/Tenancy/TenantScope.php`: agrega `WHERE tenant_id = ?` a **todas** las consultas.
- `app/Tenancy/BelongsToTenant.php`: el trait que aplica el scope y completa `tenant_id` al crear.

**Preguntas típicas:**
- *¿Cómo evitás que una empresa vea datos de otra?* Con un global scope que filtra por `tenant_id`
  en todas las consultas, y tests que intentan acceder a datos ajenos y esperan un 404.
- *¿Por qué 404 y no 403?* Con un 403 confirmás que ese id existe. Con un 404, el recurso de otra
  empresa es indistinguible de uno que no existe.
- *¿Qué pasa si se olvida fijar la empresa?* El scope "falla cerrado": devuelve cero filas en vez de todas.
- *¿Por qué `User` no tiene el scope?* Porque el login busca al usuario por email antes de saber su
  empresa. Por eso el listado de usuarios filtra por `tenant_id` a mano.

---

## 3. RBAC (control de acceso basado en roles)

**Qué es.** Cada usuario tiene un rol y cada rol tiene una lista de permisos. El código consulta
**permisos**, no roles. Así, cambiar lo que puede hacer un rol se hace en un solo lugar.

**Dónde está:** `app/Enums/Role.php` (qué permisos tiene cada rol), `app/Providers/AppServiceProvider.php`
(un Gate por permiso) y `routes/api.php` (`->can('invoices.void')`).

**Preguntas típicas:**
- *¿Diferencia entre autenticación y autorización?* Autenticación es saber **quién sos** (login,
  token). Autorización es saber **qué podés hacer** (permisos).
- *¿Por qué permisos y no `if ($user->role === 'admin')`?* Porque los ifs por rol se desparraman
  por todo el código. Con permisos, sumar un rol nuevo es sumar una línea en `Role`.
- *¿Dónde se controla?* En el servidor, siempre. El frontend puede esconder botones, pero la
  seguridad está en la API.

---

## 4. Dinero: por qué centavos y no float

**Qué es.** Los `float` no representan bien los decimales: en PHP, `0.1 + 0.2` da
`0.30000000000000004`. En un sistema contable, esos errores se acumulan.

**Solución:** guardar todo en **centavos como enteros** ($1.210,00 = `121000`) y hacer las cuentas
con **bcmath** (`bcmul`, `bcadd`), que opera con texto y precisión exacta.

**Dónde está:** `app/Support/Money.php` y `app/Services/InvoiceCalculator.php`.

**Preguntas típicas:**
- *¿Cómo redondeás el IVA?* Por renglón, al centavo, mitad hacia arriba. El total es la suma de los
  renglones, así coincide con lo que se ve impreso.
- *Ejemplo:* 2 × $18.500,50 = $37.001,00; el IVA del 10,5% es $3.885,105, que redondeado da $3.885,11.
  Está en `tests/Unit/InvoiceCalculatorTest.php`.

---

## 5. Pasarela de pago (Mercado Pago)

**El flujo completo:**
1. La factura se emite.
2. `POST /invoices/{id}/checkout` crea una **preferencia** en Mercado Pago y devuelve un link de pago.
3. El cliente paga en la página de Mercado Pago.
4. Mercado Pago avisa al sistema con un **webhook**: `POST /api/webhooks/mercadopago/{empresa}`.
5. El sistema verifica la firma, consulta el pago a la API y, si está todo bien, marca la factura como pagada.

**Dónde está:** `app/Payments/`. La interfaz `PaymentGateway` define qué hace cualquier pasarela.
`MercadoPagoGateway` es una implementación y `FakeGateway` es otra, para probar sin cuenta.

**Preguntas típicas:**
- *¿Por qué una interfaz?* Para cambiar o sumar una pasarela, por ejemplo Stripe, sin tocar la
  lógica de facturas. Es el principio de inversión de dependencias (la "D" de SOLID).
- *¿Por qué cada empresa tiene sus propias credenciales?* Porque en un SaaS cada empresa cobra a
  sus clientes con su propia cuenta. La plata no pasa por la plataforma.

---

## 6. Webhooks

**Qué es.** Una URL de tu sistema que **otro sistema llama** cuando pasa algo. En vez de preguntar
a cada rato "¿ya pagaron?" (polling), Mercado Pago te avisa.

**Los 4 problemas de un webhook y cómo se resuelven acá:**

1. **Cualquiera puede llamar a tu URL.** → **Firma HMAC.** Mercado Pago firma cada aviso con una
   clave secreta que solo conocen vos y ellos. Se recalcula el hash y se compara con `hash_equals`
   (comparación en tiempo constante, para evitar ataques que miden cuánto tarda la comparación).
   Archivo: `MercadoPagoGateway::verifySignature`.
2. **El mismo aviso puede llegar dos veces.** → **Idempotencia.** Cada aviso se guarda en
   `webhook_events` con un índice único. Si vuelve a llegar, la base lo rechaza y se responde
   `duplicate`. Archivo: `PaymentNotificationHandler`.
3. **No hay que creerle al cuerpo del aviso.** → Del aviso solo se usa el id del pago. El estado y
   el monto se **consultan a la API** de Mercado Pago.
4. **¿Qué pasa si algo falla a mitad de camino?** → Todo corre en una **transacción**. Si la consulta
   a Mercado Pago falla, se revierte todo y se responde un error. Mercado Pago **reintenta** más tarde.

Además: si el monto pagado no coincide con el total, **no** se marca como pagada y queda registrado
en la auditoría.

**Preguntas típicas:**
- *¿Qué es idempotente?* Que repetir la operación da el mismo resultado que hacerla una vez.
- *¿Qué respondés si el aviso es de algo que no te interesa?* Un 200 con `ignored`, para que no reintenten.
- *¿Cómo probás un webhook sin Mercado Pago?* Con `Http::fake()` se simulan las respuestas de la API,
  y el test arma la firma igual que Mercado Pago. Ver `tests/Feature/MercadoPagoWebhookTest.php`.

---

## 7. Seguridad (resumen para la entrevista)

- **Contraseñas** hasheadas con bcrypt (el cast `'password' => 'hashed'`).
- **Tokens de API** con Sanctum: se guarda solo el hash del token.
- **Credenciales de pago encriptadas** en la base con la `APP_KEY` (cast `'encrypted'`).
- **Límite de intentos** en el login y el registro (`throttle`).
- **Validación** de todos los datos que entran, incluido el CUIT con dígito verificador.
- **Consultas parametrizadas** de Eloquent, que protegen contra inyección SQL.
- **Aislamiento entre empresas** y **permisos por rol** probados con tests.

---

## 8. Tests

- `tests/Unit`: funciones puras (cálculos, CUIT). No usan base de datos.
- `tests/Feature`: la API completa, petición por petición, con una base SQLite en memoria que se
  rearma en cada test (`RefreshDatabase`).
- `Sanctum::actingAs($user)` simula un usuario logueado.
- `Http::fake()` simula APIs externas.

**Ejercicio:** en `TenantScope.php`, comentá la línea del `where` y corré `php artisan test`. Vas a
ver fallar los tests de aislamiento. Así se comprueba que un test protege algo de verdad.

---

## 9. Lo que no tiene (y conviene saber explicar)

- **Facturación electrónica ARCA (ex AFIP):** en Argentina, una factura válida necesita un **CAE**
  que da ARCA por web service. Acá la numeración es interna.
- **Nota de crédito:** una factura pagada no se anula, se compensa con una nota de crédito.
- **Zero-downtime:** desplegar sin cortar el servicio. Se logra con migraciones compatibles hacia
  atrás (primero agregar columnas y después borrar las viejas, en dos despliegues) y cambiando de
  versión de forma atómica, con una carpeta nueva y un symlink (como hacen Envoyer o Deployer).
- **Concurrencia en la numeración:** `lockForUpdate` bloquea filas en MySQL/PostgreSQL. SQLite no
  lo soporta, pero bloquea la base entera al escribir, así que el resultado es el mismo.
