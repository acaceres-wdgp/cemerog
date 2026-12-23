# Decisiones de arquitectura (ADRs)

## ADR-001: Stack tecnológico

**Fecha**: 2026-10  
**Estado**: Aceptado

### Decisión

Laravel 13 + Inertia 3 + React 19 + TypeScript + Tailwind CSS 4 + shadcn/ui.

Actualizado el 23/11/2026 para reflejar las versiones mayores declaradas en `composer.json` y `package.json` y bloqueadas en `composer.lock` y `package-lock.json`. La decisión inicial usaba Laravel 12 e Inertia 2.

### Justificación

- Laravel es el estándar en el ecosistema PHP dominicano; facilita contratación.
- Inertia elimina la complejidad de una API REST separada para una app de una sola empresa.
- React + TypeScript: mejor ergonomía para formularios complejos clínicos.
- shadcn/ui: componentes de alta calidad sin vendor lock-in, personalizables.
- Tailwind CSS 4: mejor rendimiento y DX que versiones anteriores.

---

## ADR-002: Autenticación por username (no email)

**Fecha**: 2026-10  
**Estado**: Aceptado

### Decisión

Los usuarios se autentican con `username` y `password`. El email es opcional.

### Justificación

- Entorno clínico interno: los empleados no necesariamente tienen email corporativo.
- El username es más simple de recordar en contexto de rotación de personal.
- No hay recuperación de contraseña por email – el administrador lo resetea manualmente.
- Sin registro público: todos los usuarios los crea el administrador.

---

## ADR-003: Sin correo transaccional

**Fecha**: 2026-10  
**Estado**: Aceptado

### Decisión

No se implementa envío de correos (recuperación de contraseña, notificaciones, etc.).

### Justificación

- Clínica pequeña, gestión interna de credenciales.
- Reduce complejidad de infraestructura (sin SMTP, sin configuración de dominio).
- Si en el futuro se requiere, se puede agregar sin romper nada.

---

## ADR-004: Dinero en centavos (entero)

**Fecha**: 2026-10  
**Estado**: Aceptado

### Decisión

Todos los valores monetarios se almacenan como `INTEGER` en la base de datos, representando centavos.

### Justificación

- Evita errores de precisión de punto flotante en cálculos financieros.
- `150050` = RD$1,500.50 – fácil de razonar.
- Función `formatMoney(centavos)` centraliza el formato visual.
- Convención estándar en sistemas de facturación.

---

## ADR-005: Una sola clínica (sin multi-tenancy)

**Fecha**: 2026-10  
**Estado**: Aceptado

### Decisión

El sistema está diseñado para una sola clínica. No habrá multi-tenancy.

### Justificación

- El cliente es una clínica específica.
- Multi-tenancy agrega complejidad significativa sin beneficio actual.
- Si en el futuro se requiere multi-tenancy, se puede migrar con `stancl/tenancy`.

---

## ADR-006: Despliegue en Laravel Forge + DigitalOcean

**Fecha**: 2026-10  
**Estado**: Propuesto

### Decisión

Servidor administrado con Laravel Forge sobre un Droplet de DigitalOcean.

### Justificación

- Forge abstrae la configuración de servidor, Nginx, SSL, workers.
- DigitalOcean está disponible en la región de Nueva York (latencia aceptable desde RD).
- Alternativa evaluada: Railway – descartada por costo a escala.

---

## ADR-007: Spatie Permission para roles y permisos

**Fecha**: 2026-10  
**Estado**: Aceptado

### Decisión

Usar `spatie/laravel-permission` para gestión de roles y permisos.

### Justificación

- Solución madura y bien documentada.
- 8 roles predefinidos cubren todos los casos de uso.
- Permisos granulares `module.<key>.access` permiten control fino.
- Idempotente mediante `firstOrCreate` en seeders.

---

## ADR-008: Sin Laravel Fortify

**Fecha**: 2026-10  
**Estado**: Aceptado

### Decisión

Desinstalar `laravel/fortify`, que venía con el starter kit, junto con sus dependencias de passkeys y 2FA. La autenticación es código propio: `LoginController`, `LoginRequest` y `ChangePasswordController`.

### Justificación

- Solo el administrador gestiona accesos y contraseñas. No hay registro público, recuperación de contraseña, verificación de email, 2FA ni passkeys.
- Fortify ya tenía sus rutas desactivadas (`ignoreRoutes()`), pero su configuración mantenía activados el registro y la recuperación. Bastaba quitar esa línea para abrirlos.
- Sin la dependencia, esas funciones no pueden reactivarse por accidente. `NoPublicAuthRoutesTest` verifica que Fortify no está instalado y que sus rutas dan 404.

### Limpieza

- La migración `drop_passkeys_and_two_factor_columns` elimina la tabla `passkeys` y las 3 columnas de 2FA de `users`. Su `down()` las restaura, y `DropPasskeysAndTwoFactorTest` verifica ambos sentidos.
- `@laravel/passkeys` también se desinstaló de npm.

---

## ADR-009: Los pacientes son expedientes permanentes

**Fecha**: 2026-10  
**Estado**: Aceptado

### Decisión

No existe borrado ni desactivación de pacientes. Una vez creado, un expediente es permanente.

- Se eliminó `SoftDeletes` del modelo `Patient`.
- Se eliminaron las columnas `deleted_at` e `is_active` de la tabla `patients`.
- Se eliminó la ruta `DELETE /registro/pacientes/{patient}`.

### Justificación

- Los expedientes clínicos son documentos legales; borrarlos viola regulaciones de salud.
- La desactivación genera inconsistencias: un turno o consulta sin paciente referenciado.
- Si un paciente "deja de venir", simplemente no tiene atenciones nuevas; sigue visible en el historial.
- Simplifica la lógica de búsqueda y el ORM (sin `withTrashed`, sin scopes de `is_active`).

### Consecuencias

- El administrador puede editar datos personales (nombre, documento, teléfono) si hay un error.
- No hay forma de "archivar" o "desactivar" un paciente desde la interfaz.
- Las búsquedas devuelven todos los pacientes registrados históricamente.

---

## ADR-010: Cifrado y hashes de document_number y phone

**Fecha**: 2026-10  
**Estado**: Aceptado

### Decisión

`document_number` y `phone` se cifran mediante atributos (`Attribute`) del modelo `Patient`, que llaman a `App\Support\Pii::encrypt` y `Pii::decrypt` (`Crypt::encryptString` / `Crypt::decryptString`, sin serialización PHP). Solo `email` usa el cast `encrypted` de Eloquent. Nunca combinar un cast `encrypted` con un `Attribute` sobre la misma columna.

Para búsquedas exactas e índices únicos se guardan columnas `document_number_hash` y `phone_hash` (HMAC-SHA256 de `config('app.key')`). `phone_hash` usa solo los dígitos del teléfono mediante `Pii::hash()`. La normalización original de `document_number_hash` también usaba solo dígitos; ADR-014 la reemplazó por normalización según el tipo de documento mediante `Pii::documentHash($type, $number)`.

Actualizado el 23/11/2026 para reflejar la implementación actual y la normalización definida en ADR-014.

### Justificación

- Los campos cifrados no son consultables con `LIKE` en la base de datos.
- Para cédulas, al normalizar a solo dígitos antes de hashear, `031-0234567-8`, `03102345678` y `(031) 023-4567-8` producen el mismo hash → el sistema los reconoce como el mismo documento. Los tipos alfanuméricos conservan letras y dígitos según ADR-014.
- HMAC-SHA256 (no SHA simple) evita ataques de preimagen con rainbow tables, usando la clave de la app como secreto.

### Consecuencias

- Al guardar un paciente, el evento `saving` calcula `document_number_hash` mediante `Pii::documentHash` cuando ya está disponible `document_type`. El mutador de `phone` calcula `phone_hash` mediante `Pii::hash`.
- La regla `UniqueDocumentNumber` también usa `Pii::documentHash` con el tipo de documento para mantener la misma normalización.
- El backfill se ejecuta en la migración `add_phone_hash_to_patients` para registros existentes.

---

## ADR-011: Registro no aparece en el sidebar

**Contexto:** El módulo Registro (/registro) requiere siempre un flujo consciente (crear atención nueva o para paciente existente). Mostrarlo en el sidebar invitaba a ir directo sin pasar por la lista de pacientes, aumentando el riesgo de duplicados.

**Decisión:** Quitar "Registro de pacientes" del sidebar. La ruta /registro sigue existiendo y protegida por `module.registro.access`. Se accede únicamente desde botones explícitos: "Nuevo paciente" en /pacientes, "Nueva atención" en el panel lateral, y accesos del Tablero, Inicio y Citas.

**Consecuencias:** El sidebar de Recepción muestra: Tablero de atenciones, Pacientes y Citas. El ítem Pacientes usa `activeFor: ['/registro']` para mantenerse resaltado cuando el usuario navega a /registro.

---

## ADR-012: Restaurar soft deletes en pacientes

**Fecha**: 2026-10-24
**Estado**: Aceptado

### Contexto

La tabla `patients` originalmente tenía `deleted_at` (soft deletes). Una migración anterior eliminó la columna. Con el sistema en producción, necesitamos eliminar registros de pacientes sin perder la integridad referencial (turns, appointments, etc.).

### Decisión

Restaurar el trait `SoftDeletes` en `App\Models\Patient` mediante la migración `2026_10_24_300000_restore_soft_deletes_to_patients.php`.

Todos los endpoints que muestran listas de registros relacionados (`/tablero`, `/citas`) filtran con `->whereHas('patient')` para excluir filas huérfanas. El endpoint `/registro?paciente=` ignora silenciosamente pacientes eliminados (retorna `patient: null`) en lugar de 404, para evitar romper flujos de navegación con IDs en caché.

### Consecuencias

- `Patient::query()` y `Patient::find()` excluyen automáticamente registros con `deleted_at != null`.
- Los endpoints `/pacientes`, `/pacientes/buscar` y `/registro?paciente=` no requieren cambios adicionales gracias al scope automático de Eloquent.
- `TableroController` y `CitasController` añaden `->whereHas('patient')` para evitar null pointer en el mapeo `$t->patient->full_name`.
- Se cubre con 6 tests en `tests/Feature/Pacientes/SoftDeletesTest.php`.
- La UI no ofrece eliminar pacientes: el botón "Eliminar paciente" en la vista de edición fue removido (ver ADR-013).

---

## ADR-014: Hash por tipo de documento (documentHash)

**Fecha**: 2026-10-25
**Estado**: Aceptado

### Contexto

ADR-010 introdujo `document_number_hash` calculado solo sobre los dígitos del valor, lo cual era correcto para cédulas dominicanas (formato `NNN-NNNNNNN-N`). Sin embargo, dos pasaportes con letras distintas pero los mismos dígitos —p.ej. `AB123456` y `XY123456`— producían el mismo hash `hash('123456')`, violando la unicidad en DB o silenciando duplicados en búsquedas.

El mismo problema afectaba los códigos generados para `no_tiene` (prefijo `GEN-` + caracteres alfanuméricos).

### Decisión

Reemplazar la normalización de solo-dígitos por una normalización dependiente del tipo de documento:

| Tipo                                         | Normalización antes del hash           |
| -------------------------------------------- | -------------------------------------- |
| `cedula`                                     | Solo dígitos (`/[^\d]/` eliminado)     |
| `pasaporte`, `cedula_extranjera`, `no_tiene` | Mayúsculas [A-Z0-9] (letras + dígitos) |

La lógica centralizada vive en `Pii::documentHash(string $type, string $number): string`.

`Pii::hash()` queda sin cambios para `phone_hash` (dígitos siguen siendo la normalización correcta para teléfonos).

### Cambios

- `app/Support/Pii.php`: nuevo método `documentHash()`.
- `app/Models/Patient.php`: el hash se calcula en el evento `saving` (en lugar del setter) para garantizar que `document_type` ya esté disponible.
- `app/Rules/UniqueDocumentNumber.php`: acepta `type` como segundo parámetro.
- `app/Http/Requests/StorePatientRequest.php`, `UpdatePatientRequest.php`, `RegisterArrivalRequest.php`: pasan `document_type` al construir la regla.
- `app/Actions/CreatePatient.php`, `app/Actions/Patients/SearchPatients.php`: usan `documentHash`.
- `app/Http/Controllers/Modules/PacientesController.php`: `exists()` y `index()` usan `documentHash`.
- `resources/js/pages/registro/index.tsx`: envía parámetro `tipo` al endpoint `/registro/pacientes/existe`.
- Migración `2026_10_25_233835_recalculate_document_number_hashes.php`: recalcula todos los hashes existentes con la nueva lógica; aborta si detecta que los nuevos hashes producirían duplicados.

### Consecuencias

- Dos pasaportes con distintos prefijos de letras pero mismos dígitos ya no colisionan.
- La función `down()` de la migración restaura el algoritmo antiguo (solo dígitos), lo que en sí puede producir duplicados para pasaportes que usaban letras distintas — este es el bug documentado que `up()` corrige.

---

## ADR-013: Unicidad de turno por médico (no por paciente)

**Fecha**: 2026-10-25
**Estado**: Aceptado

### Contexto

El chequeo original en `RegisterArrival` bloqueaba cualquier nuevo turno si el paciente ya tenía uno abierto ese día, independientemente del médico. Esto impedía que una secretaria registrara a un paciente con el Dr. A y luego con el Dr. B en la misma visita (p. ej., Medicina General + Pediatría).

### Decisión

La unicidad del turno abierto se verifica por `(patient_id, doctor_id, fecha, status IN ('espera', 'en_consulta'))`. Un paciente puede tener varios turnos abiertos el mismo día siempre que sean con médicos distintos. Solo se bloquea un segundo turno con el _mismo_ médico.

### Cambios

- `RegisterArrival::handle`: añade `where('doctor_id', $attention['doctor_id'])` al chequeo.
- `PatientHasOpenTurnException`: el mensaje incluye el nombre del médico.
- `PacientesController::search` y `RegistroController::patientPayload`: devuelven `open_turns_today` (lista de `{ doctor_name, status }`) en lugar de los flags planos `has_open_turn_today` + `open_turn_status`.
- Frontend (`registro/index.tsx`): la UI advierte sobre turnos abiertos por médico pero no bloquea el formulario — el servidor es quien valida.

### Consecuencias

- El índice único necesario para prevenir condiciones de carrera sería `(patient_id, doctor_id, DATE(arrived_at), status)`, pero como el status cambia a lo largo del turno, se mantiene la validación en la capa de aplicación (sin índice único en DB).
- Los tests C9–C15 en `RegisterArrivalTest` cubren todos los escenarios.

---

## ADR-015: Médico = registro en `doctors` vinculado a un usuario; el rol no basta

**Fecha**: 2026-10-27
**Estado**: Aceptado

### Contexto

Inicialmente se consideró usar únicamente el rol `medico` de spatie/laravel-permission para identificar a los médicos del sistema. Sin embargo, un médico tiene atributos propios (nombre, exequátur, teléfono, especialidad, consultorio) que no pertenecen al modelo `User`. Además, un mismo usuario podría tener múltiples roles (p. ej. `administrador` + `medico`).

### Decisión

Un médico es siempre un registro en la tabla `doctors`. El vínculo con `users` es opcional (`user_id` nullable), pero cuando existe define el acceso al sistema:

1. **Crear usuario nuevo** (`access_mode=create_user`): se genera automáticamente un `User` con rol `medico`, `must_change_password=true` y contraseña temporal de 10 caracteres (alfabeto sin 0/O/l/1). Las credenciales se entregan **una sola vez** via `Inertia::flash('credentials', …)` y nunca se persisten en texto plano.

2. **Vincular usuario existente** (`access_mode=link_user`): se asocia un `User` ya existente y se le añade el rol `medico` sin quitar sus roles actuales (un administrador-médico conserva ambos roles).

3. **Sin acceso** (`access_mode=none` o `user_id=null`): el doctor existe en el catálogo pero no puede iniciar sesión como médico.

El rol `medico` por sí solo no garantiza que el usuario esté vinculado a un registro en `doctors`. La relación es `doctors.user_id → users.id` (BelongsTo).

### Cambios

- `app/Actions/Doctors/GenerateDoctorCredentials.php`: genera username (primera letra del nombre + primer apellido, sin acentos, sin prefijo Dr./Dra., sufijo numérico en colisión) y contraseña temporal.
- `app/Actions/Doctors/ResetDoctorPassword.php`: genera nueva contraseña temporal y activa `must_change_password`.
- `app/Actions/CreateDoctor.php` / `UpdateDoctor.php`: transacción que crea/vincula el user junto con el doctor.
- `DoctoresController`: nuevo endpoint `POST /{doctor}/reset-password`; `toggleDoctor` sincroniza el estado activo del user vinculado; `updateDoctor` sincroniza el nombre del user al cambiar el nombre del doctor.
- Frontend `doctores/index.tsx`: sección "Sistema de acceso" con radio buttons; diálogo de credenciales de un solo uso con botones Copiar e Imprimir.

### Consecuencias

- No se puede tener dos registros `doctors` apuntando al mismo `user_id` (validado por `Rule::unique`).
- Desactivar un doctor desactiva su user; reactivarlo lo reactiva.
- Cambiar el nombre del doctor sincroniza el campo `name` del user (no el `username`).
- La contraseña temporal nunca se almacena en texto plano; solo viaja en la respuesta inmediata.

---

## ADR-016: Cuenta diaria por paciente; precio y honorario por médico guardados en cada cargo

**Fecha**: 2026-10-27
**Estado**: Aceptado

### Contexto

Al llegar un paciente se necesita registrar qué consumió ese día (consultas, laboratorio, etc.) para poder facturarle. Los médicos cobran honorarios sobre lo facturado, que se liquidan posteriormente. Los precios pueden cambiar, pero los cargos históricos deben preservar el precio vigente al momento de la atención.

### Decisión

1. **Precio y honorario por médico** (`doctors.consultation_price`, `doctors.consultation_fee`, ambos en centavos). La especialidad sigue teniendo `consultation_price` como referencia; al crear un doctor se inicializa con ese valor, pero cada médico puede tener un precio diferente. Validación: `consultation_fee ≤ consultation_price`.

2. **Cuenta diaria por paciente** (`accounts`): una sola cuenta agrupa todo lo consumido por un paciente en un día. Si llega con dos médicos distintos, hay una cuenta con dos cargos. Si la cuenta del día ya fue facturada y el paciente regresa el mismo día, se abre otra cuenta nueva.

3. **Cargo de consulta** (`account_charges`, `type=consulta`): al registrar la llegada se crea un cargo con `unit_price = doctor.consultation_price` y `doctor_fee = doctor.consultation_fee` en ese instante. Cambios posteriores de precio no afectan el cargo guardado.

4. **Liquidación de honorarios**: la tabla `account_charges.doctor_fee` guarda el honorario por cargo individual. La liquidación total por período es responsabilidad del módulo de Facturación (futuro).

5. **Ciclo de vida de la cuenta**:
    - `abierta`: desde el primer cargo del día hasta el último alta.
    - `pendiente_facturar`: cuando el último turno abierto del paciente ese día recibe el alta.
    - `facturada` / `anulada`: gestionados por Facturación (futuro).

6. **Visibilidad de cargos en Consulta**: médico+administrador ve todos los cargos de la cuenta; médico sin rol administrador ve solo los cargos que generó él (`doctor_id = user's doctor id`).

### Justificación

- Capturar el precio al momento del cargo evita disputas cuando los precios cambian.
- Una sola cuenta por día simplifica la facturación y el cuadre de caja.
- `lockForUpdate()` en `GetOrOpenDailyAccount` previene que dos llegadas concurrentes creen cuentas duplicadas.
- El honorario se guarda por cargo (no como porcentaje) para soportar honorarios fijos o mixtos en el futuro.

### Consecuencias

- `RegisterArrival` ahora llama `GetOrOpenDailyAccount` y `AddConsultationCharge` en la misma transacción.
- El módulo de Facturación deberá leer `accounts` con `status = pendiente_facturar` para generar facturas.
- La liquidación de honorarios (`doctor_fee` acumulado por médico y período) es responsabilidad de un módulo futuro (`honorarios` o `cuadre`).

---

## ADR-017: Facturación al final, una caja, cobros por turno

**Contexto:** La clínica es pequeña y cobra al final de la atención. Tiene una sola caja, que manejan la secretaria o el cajero.

**Decisión:**

- Una factura por cuenta del día (no por servicio). Facturar no requiere turno; cobrar sí.
- Las facturas y los recibos son inmutables: los errores se corrigen anulando, solo el administrador y con motivo. Un recibo solo se anula dentro de su turno, para que un cuadre cerrado no cambie.
- Un único turno de caja abierto (índice único `cash_shifts.open_lock`). El sistema muestra el efectivo esperado; el cajero cuadra y cierra.
- El descuento reduce el honorario del médico en proporción (`invoice_lines.doctor_fee`), porque los honorarios se pagan por lo facturado.
- Sin impuestos ni seguros (ARS) por ahora; `invoices.ncf` queda listo para cuando se usen comprobantes fiscales.

**Consecuencias:** la liquidación de honorarios se calculará con `invoice_lines.doctor_fee` de facturas no anuladas.

---

## ADR-018: El alta no cierra la facturación; cargos de otras áreas

**Fecha**: 2026-10  
**Estado**: Aceptado (5.3 implementado; el resto, con los módulos de Emergencia, Laboratorio e Imágenes)

**Contexto:** Además de la consulta habrá cargos de medicación en Emergencia, análisis e imágenes, que pueden ocurrir después del alta médica.

**Decisión:**

- La cuenta es de la visita del día, no de la consulta. El alta cierra la parte clínica; la cuenta pasa a «Pendiente de facturar» cuando no quedan turnos abiertos.
- **Un cargo se genera cuando el servicio se realiza**, no cuando se indica: medicación al administrarla, análisis e imágenes al hacerlos en la clínica.
- **Una indicación no bloquea la facturación.** El paciente puede hacerse los análisis o las imágenes en otro lugar. Caja ve un recordatorio («tiene análisis indicados») para avisarle, nada más.
- **Caja factura lo que hay.** Un cargo que llega después de facturar va a una cuenta nueva y sale en otra factura; una factura emitida no se modifica.
- **Mismo día, sin facturar:** si el paciente vuelve, se reabre su cuenta del día (`GetOrOpenDailyAccount`) y todo sale en una sola factura. Si ya se facturó, o la cuenta se anuló por vacía, se abre una cuenta nueva.
- **Otro día:** siempre factura nueva. Análisis e imágenes se registran desde su propio módulo, sin turno de consulta; ese módulo abre o usa la cuenta del día del paciente.

---

## ADR-019: Emergencia — ingreso rápido, cubículos y cargos

**Fecha**: 2026-10  
**Estado**: Aceptado

**Decisión:**

- **Ingreso rápido** con lo mínimo: nombre (o **N.N. · Sin identificar**), documento (o tipo «No tiene»), sexo, cubículo, médico de turno y motivo. Primero se busca al paciente por identificación; si existe, no se tocan sus datos. Sin edad ni prioridad inicial.
- `patients.birth_date` pasa a ser opcional y `patients.profile_incomplete` marca al paciente hasta que Recepción guarde su ficha completa.
- **Cubículos** configurables por el administrador (`emergency_cubicles`), sin release. Un cubículo tiene un solo paciente a la vez: `emergencies.occupied_cubicle_id` es único y se libera al dar el alta.
- **Cargo de emergencia** al ingresar, con el precio de `settings.emergency_fee`. La emergencia guarda su `account_id`: todo lo que se aplique durante la estancia va a esa cuenta, aunque pase la medianoche, y la cuenta sigue abierta mientras la emergencia esté activa.
- `account_charges.type` pasa de enum a texto validado en la aplicación, para sumar `emergencia` e `insumo`.
- Medicamentos e insumos salen del catálogo (`inventory_items`, solo el administrador lo edita). Aplicarlos descuenta existencia sin bloquear al llegar a 0. Un medicamento traído por el paciente se registra sin cargo y sin tocar el inventario.

---

## ADR-020: Inventario sencillo — artículo único, costo por proveedor, entradas

**Fecha**: 2026-10  
**Estado**: Aceptado

**Decisión** (lo más simple posible mientras llega el feedback del cliente):

- **Un artículo por medicamento o insumo**, con una **existencia global**. No se lleva existencia por lote. El artículo guarda el lote y el vencimiento de la última entrada y su último costo.
- **Proveedores como entidad** (`suppliers`). Todavía no hay cuentas por pagar, pero la estructura queda lista. Cada entrada dice de qué proveedor vino y a qué costo, y se guarda el **último costo de cada proveedor** por artículo (`inventory_item_supplier`). Los insumos siguen el mismo mecanismo.
- **Entradas** numeradas `ENT-0001` (el prefijo `E-` ya lo usan las emergencias). Una línea puede crear un producto que no estaba en el catálogo.
- **Ajuste de existencia** con motivo (conteo físico, merma, vencido), con registro de la existencia anterior y la diferencia. La existencia puede quedar negativa porque aplicar en Emergencia nunca se bloquea; el ajuste la corrige.
- El **rol almacén** y el administrador editan el catálogo, los proveedores y registran entradas.

---

## ADR-021: Laboratorio — catálogo con parámetros, órdenes y cobro al tomar la muestra

**Fecha**: 2026-11  
**Estado**: Aceptado

**Decisión:**

- **Catálogo de análisis** (`lab_tests`) con **parámetros**: numéricos (mínimo, máximo y unidad) o de texto (valor normal). Así se marca solo lo que está fuera de rango. Lo edita el administrador.
- **Órdenes** (`lab_orders`, `L-0001`) desde Consulta (médico del turno) y Emergencia. Estados: ordenada → muestra tomada → resultado ingresado → validada → entregada, o cancelada.
- **Se cobra al tomar la muestra**, no al ordenar (ADR-018). Va a la cuenta de la emergencia si sigue abierta; si no, a la cuenta del día del paciente. Una orden que se hará en otro laboratorio se cancela con motivo y no se cobra.
- **Los resultados guardan una copia** del nombre y la referencia de cada parámetro, para que un cambio posterior en el catálogo no altere resultados ya emitidos.
- **Validan el bioanalista y el administrador.** Para validar hacen falta todos los resultados. Lo validado aparece en Consulta («Órdenes y cargos»), en Emergencia y en el historial clínico.
- El paciente que viene solo a estudios se registra en Registro («Solo análisis o imágenes»). Imágenes: ver ADR-022.

---

## ADR-022: Imágenes — una orden por estudio, cobro al realizar, informe firmado

**Fecha**: 2026-11  
**Estado**: Aceptado

**Decisión:**

- **Catálogo de imágenes** (`imaging_studies`, código `I-01`) con modalidad (Radiografía, Sonografía, Tomografía, Mamografía, Otro), preparación y precio. Lo edita el administrador.
- **Una orden por estudio** (`imaging_orders`, `I-0001`), porque cada estudio tiene su propio informe y su propio estado: ordenada → realizado → informe en redacción → informe listo → entregado, o cancelada. Se ordena desde Consulta, Emergencia y Registro («Solo análisis o imágenes»), en el mismo diálogo que los análisis.
- **Se cobra al marcar «Estudio realizado»** (ADR-018). Va a la cuenta de la emergencia si sigue abierta; si no, a la cuenta del día. Una orden que se hará en otro centro se cancela con motivo y no se cobra.
- **Firman el rol imágenes y el administrador.** Para firmar hacen falta hallazgos y conclusión. Un informe firmado ya no se modifica. Aparece en Consulta, en Emergencia y en el historial clínico.
- **Adjuntos** (imágenes, PDF, DICOM; hasta 20 MB) en el **disco privado**. Se descargan solo a través de la aplicación, para quien tiene acceso a Imágenes, Consulta o Emergencia, porque son datos clínicos.

---

## ADR-023: Internamiento — una cuenta por estancia y habitación cobrada al alta

**Fecha**: 2026-11  
**Estado**: Aceptado

**Decisión:**

- **Habitaciones y camas** se administran en _Administración › Habitaciones y camas_. Cada tipo (Privada, Semiprivada, Suite) define el precio por día. Una cama está libre, ocupada o en limpieza.
- **Ingreso** desde Emergencia («Internar»), Consulta («Ingresar») o directamente desde el mapa, con cama, médico tratante, diagnóstico de ingreso (CIE-10 en texto) y tratamiento inicial. La emergencia se cierra como traslado y la consulta como atendida.
- **Una cuenta por estancia.** Se continúa la cuenta de la atención de origen y no se cierra mientras el paciente esté internado. Lo que se hace en días siguientes (medicamentos, laboratorio, imágenes) va a esa cuenta. Los cargos siguen generándose al realizarse (ADR-018).
- **La habitación se carga al dar el alta**: días × precio por día. El día de ingreso es el día 1 y el día del alta también cuenta. Cada día se cobra al precio de la cama en la que estaba el paciente al empezar ese día, así que un cambio de habitación aplica su precio desde el día siguiente. Mientras tanto, «Cargos acumulados» muestra la estimación.
- **Traslado**: la cama anterior queda _En limpieza_ hasta que alguien pulsa «Marcar lista».
- **Alta**: médico, enfermería o administrador, como en Emergencia. La cuenta pasa a _Pendiente de facturar_.
- **Signos vitales y aplicaciones** reutilizan las tablas de Emergencia (`admission_id`). Las notas de enfermería registran el turno: mañana (07–15), tarde (15–23) o noche.
- **Pendiente (fase 2):** hoja de medicación programada por horas. El ingreso para cirugía está en ADR-024.

---

## ADR-024: Cirugía — agenda de quirófano, cobro al realizarse

**Fecha**: 2026-11  
**Estado**: Aceptado

**Decisión:**

- **Catálogo de cirugías** en _Administración › Catálogo de cirugías_: código (`Q-01`), procedimiento, precio y duración estimada. El precio incluye el uso del quirófano. Los honorarios de cirujano y anestesiólogo quedan fuera por ahora.
- **Quirófanos** configurables por el administrador. Se empieza con «Quirófano 1».
- **Programar** (médicos y administrador). Desde la agenda la cirugía queda **ambulatoria**, o en la estancia si el paciente ya está internado. Desde el ingreso, «Ingreso para cirugía» interna al paciente y programa la cirugía en un paso; su cama muestra _Internado por cirugía_.
- **No se permiten solapes** en un mismo quirófano. Una cirugía cancelada libera su horario.
- **Estados:** programada → en quirófano → realizada, o cancelada con motivo. Mientras está programada se puede reprogramar o cancelar. Médicos, enfermería y administrador la pasan a quirófano y la marcan como realizada.
- **Se cobra al realizarse** (ADR-018). Va a la cuenta de la estancia si el paciente está internado (ADR-023). Si no, va a la cuenta del día, que pasa a facturación si no queda nada abierto. Una cirugía cancelada no se cobra.
- El anestesiólogo es opcional. Las cirugías se numeran `Q-000001`.

---

## ADR-025: Sin página central de precios; cada precio vive en su catálogo

**Fecha**: 2026-11  
**Estado**: Aceptado

**Contexto:** _Administración › Catálogos de precios_ (`/admin/precios`) era una maqueta estática: datos escritos en el frontend, sin backend y con botones «Editar» que no hacían nada. Mostraba precios que contradecían los reales (p. ej. cesárea RD$85,000 frente a RD$45,000 en el catálogo de cirugías, que es el que se cobra) y una pestaña «Servicios» sin tabla detrás.

**Decisión:** se elimina la página, su ruta, su entrada en el menú y el permiso `module.precios.access` (migración `remove_precios_permission`). Cada precio se administra únicamente donde vive:

| Precio                         | Dónde se administra         |
| ------------------------------ | --------------------------- |
| Consulta (por médico, ADR-016) | Doctores y especialidades   |
| Cirugías (ADR-024)             | Catálogo de cirugías        |
| Habitación por día (ADR-023)   | Habitaciones y camas        |
| Análisis de laboratorio        | Catálogo de análisis        |
| Estudios de imágenes (ADR-022) | Catálogo de imágenes        |
| Cargo de emergencia            | Administración › Emergencia |
| Artículos de inventario        | Inventario › Catálogo       |

**Consecuencias:** una sola fuente de verdad por precio. Si en el futuro se quiere una vista resumen, debe leer estas tablas, no duplicarlas.

---

## ADR-026: Sin pantalla de ajustes de usuario; la app es solo en modo claro

**Fecha**: 2026-11  
**Estado**: Aceptado

**Contexto:** `/settings` venía del starter kit de Laravel: _Perfil_ (editar el nombre propio) y _Apariencia_ (claro, oscuro o sistema), en inglés y sin enlace desde la interfaz. Editar el nombre propio ya lo hace el administrador en _Usuarios y roles_, y en un médico desincronizaba el nombre de su ficha de doctor (la sincronización va de doctor a usuario). El diseño de CEMEROG no tiene modo oscuro, pero el script de `app.blade.php` agregaba `.dark` según el sistema operativo y Tailwind 4 aplicaba las clases `dark:` de `components/ui` con `prefers-color-scheme`.

**Decisión:**

- Se eliminan `/settings`, `/settings/profile` y `/settings/appearance`, con su controller, layout, componentes y el middleware `HandleAppearance`.
- Un usuario sin módulos aterriza en `/sin-modulos`, que le pide contactar al administrador y le permite cerrar sesión. Quien tenga algún módulo y abra esa URL va a su página de inicio (`ResolveHomeRoute`), no necesariamente `/inicio`: enfermería, bioanalista, imágenes y almacén no tienen ese módulo.
- Solo modo claro: sin script de tema en `app.blade.php`, Sonner con `theme="light"` y `@custom-variant dark` en `app.css` ligado a una clase `.dark` que nunca se agrega, de modo que la preferencia del sistema operativo no cambia nada.

**Consecuencias:** el nombre de cada usuario lo gestiona solo el administrador. Para agregar modo oscuro en el futuro habría que definir tokens oscuros y una forma de elegirlo; no basta con volver a poner el script.

## ADR-027: Portal de resultados — dependencias de PDF y QR

**Contexto:** el portal público de resultados (prompt 09) descarga los resultados en PDF y la factura imprime un QR que abre el portal con el código. El proyecto no tenía ninguna librería de PDF ni de QR.

**Decisión:**

- `barryvdh/laravel-dompdf` (^3.1, sobre `dompdf/dompdf`) genera los PDF de resultados desde una vista Blade, en el servidor.
- `bacon/bacon-qr-code` (^3.0) genera el QR como SVG en el servidor. Se usa directo, sin `simplesoftwareio/simple-qrcode`, porque ese paquete solo envuelve a bacon y agrega dependencias.

**Consecuencias:** los PDF se arman sin navegador ni servicios externos, y el QR no depende de ninguna API de terceros.

## ADR-028: Portal de resultados — se entra solo con el código

**Contexto:** el portal pedía el código de la factura y, como segundo factor, la fecha de nacimiento del paciente. La clínica pidió quitar la fecha: a los pacientes les estorba y el código ya va impreso solo en su factura.

**Decisión:**

- `/resultados/acceso` recibe solo el código (se ignora una `birth_date` que mande una página vieja).
- El código tiene 8 caracteres de un alfabeto de 31 (unos 850 mil millones de combinaciones) y se guarda como hash. Cinco códigos inexistentes desde una IP la bloquean 15 minutos, así que adivinar uno sigue fuera de alcance.
- Se quita el bloqueo por código: sin fecha no hay intentos fallidos contra un código que existe.
- El QR de la factura sigue solo llenando el código; el paciente pulsa «Ver mis resultados».

**Consecuencias:** quien tenga la factura (o una foto del código) ve los resultados hasta que el código venza o se revoque. Ante un código expuesto, recepción o caja generan uno nuevo, lo que revoca el anterior.

## ADR-029: Permisos de acción además de los de módulo

**Contexto:** cerrar a mano una cuenta atascada de un día anterior (pasarla a facturar o anularla) es una acción delicada dentro de Caja. No basta con el acceso al módulo, y la clínica quiere poder dársela a alguien que no es administrador.

**Decisión:**

- Además de `module.<key>.access`, existen permisos de acción, declarados en `RolesAndPermissionsSeeder::ACTION_PERMISSIONS` con los roles que los traen. El primero es `caja.cerrar-cuentas` («Cerrar y anular cuentas atascadas»), que trae el rol administrador.
- Cualquier otro usuario lo recibe como permiso adicional en _Usuarios y roles_. Se verifica con `$user->can()` en el controlador, y el frontend recibe `can_close_accounts`.
- `cemerog:sync-permissions`, que ya corre en cada despliegue, crea el permiso y se lo asigna a sus roles.

**Consecuencias:** las acciones sensibles nuevas se agregan en `ACTION_PERMISSIONS` y en `PERMISSION_LABELS` de `AdminController`, sin crear roles nuevos.

## ADR-030: Los estudios de Consulta se facturan antes de hacerse

**Contexto:** la clínica quiere que el paciente referido desde Consulta pague el laboratorio (y las imágenes) antes de la toma de muestra, con una factura propia que lleve el código del portal de resultados. Hasta ahora el cargo entraba a la cuenta del día al tomar la muestra y se facturaba en Caja junto con la consulta (ADR-018).

**Decisión:**

- Una orden de Consulta nace «Indicada» (`ordenada`). El laboratorio la pasa a «Facturada» (`facturada`) con **Facturar**, y solo entonces se toma la muestra.
- `BillStudyOrders` crea una cuenta aparte, solo con esos estudios, y la factura con `CreateInvoice`. La factura queda pendiente de cobro en Caja y genera el código de resultados. La consulta sigue en la cuenta del día y se factura en su alta.
- Al tomar la muestra de una orden facturada no se vuelve a cargar nada.
- Emergencia e Internamiento no cambian: van directo a la muestra y se cargan a la cuenta de la estancia.
- El laboratorio y las imágenes pueden imprimir las facturas que tienen estudios.
- Una orden facturada ya no se cancela. Si hace falta, Caja anula la factura.
- «Entregada» se muestra como «Completada».

**Consecuencias:** un paciente de Consulta con análisis recibe dos facturas el mismo día: la de los análisis y la de la consulta. Las órdenes sin consulta (`externo`) también se facturan antes.

## ADR-031: Las indicaciones que nunca se facturan vencen a los 30 días

**Contexto:** con ADR-030, un estudio de Consulta queda «Indicado» hasta que se factura. Si el paciente nunca se lo hace (o se lo hace en otro centro con la indicación impresa), la orden se quedaba para siempre en las colas de Laboratorio e Imágenes y como pendiente en Consulta. No tiene cargos, así que no afecta cuentas ni facturas.

**Decisión:**

- `cemerog:expire-indicated-orders` corre cada noche (00:15) y pasa a `vencida` las órdenes de laboratorio e imágenes `ordenada` de origen Consulta o sin consulta con más de 30 días. El motivo queda en `cancel_reason`.
- Una orden vencida sale de las colas, no se factura ni se cancela, y queda en el historial como «Vencida». Si el paciente vuelve, el médico la indica de nuevo.
- Nunca vencen las órdenes facturadas (ya hay dinero de por medio: siguen hasta la muestra o hasta que Caja anule la factura), ni las de Emergencia o Internamiento.
- Las colas muestran «hace N días» en las indicadas de días anteriores.

**Consecuencias:** las colas se limpian solas siempre que el programador de Laravel esté activo en el servidor (Forge › Scheduler).

## ADR-032: Exportar facturas a Excel con openspout

**Contexto:** Caja necesita un reporte de facturas de una fecha a otra, con los filtros de la pantalla _Facturas_, que se pueda abrir en Excel (fecha, paciente, monto y contado/crédito). El proyecto no tenía librería de hojas de cálculo.

**Decisión:**

- `openspout/openspout` (^5.0) escribe el `.xlsx` en streaming: fila a fila, sin cargar todas las facturas en memoria. Necesita las extensiones `zip` y `xmlwriter` de PHP, que vienen en el PHP de Forge. Se descartó `phpoffice/phpspreadsheet` por ser mucho más pesada para solo escribir una tabla.
- `GET /facturas/exportar` usa los mismos filtros que la pantalla, incluido el nuevo periodo «Rango» (`desde`/`hasta`). Las columnas son factura, fecha (como fecha de Excel), paciente, tipo, estado y monto en pesos (número con dos decimales; en la base sigue en centavos). Las filas van de la más antigua a la más reciente.

**Consecuencias:** al desplegar hay que correr `composer install` (ya está en el script de `DEPLOYMENT.md`).

## ADR-033: Cargar el inventario del sistema anterior con un comando

**Contexto:** la clínica entregó su inventario del sistema anterior como un reporte de JasperReports (`INVENTARIO.jrprint`: producto, precio, cantidad disponible y costo). Tiene datos que corregir (costos en 0, precios por debajo del costo, una existencia negativa, cantidades dudosas), y la clínica prefiere corregirlos en producción desde Almacén.

**Decisión:**

- El reporte se convirtió una sola vez, fuera de la app, a `database/data/inventario-inicial.csv` (`nombre,tipo,precio,cantidad,costo`, en pesos). El reporte no distingue medicamento de insumo: `tipo` sale de palabras clave del nombre (jeringa, aguja, guante, gasa…) y lo demás es medicamento (293 medicamentos, 125 insumos). Se corrige en Almacén.
- `cemerog:import-inventory` crea cada producto con su código (MED-/INS-), precio y costo en centavos (costo 0 → sin costo), existencia tal cual (incluso negativa) y mínimo 0. La existencia inicial queda como ajuste «conteo» con la nota «Inventario inicial importado del sistema anterior».
- Salta los nombres que ya existen (sin distinguir mayúsculas ni espacios), corre en una transacción y lista lo que hay que revisar: precio 0, precio menor que el costo, sin costo y existencia negativa.

**Consecuencias:** se corre una vez en producción (ver `DEPLOYMENT.md`). No se añadieron dependencias.

## ADR-034: Rangos de referencia por sexo y catálogo inicial de laboratorio

**Contexto:** la clínica entregó la lista de análisis que hace, por categoría, para no cargarla a mano. Varios valores de referencia cambian entre hombres y mujeres (hemoglobina, creatinina, ferritina, hormonas…), y cada parámetro solo tenía un rango.

**Decisión:**

- `lab_test_parameters` tiene `female_min`/`female_max`. Si están, `min`/`max` son los de hombres. La toma de muestra guarda la referencia del sexo del paciente, la marca de fuera de rango y el portal usan ese rango, y sin paciente se muestran los dos («H: 13.5 – 17.5 · M: 12 – 15.5 g/dL»).
- «Máximo ≥ mínimo» se compara solo cuando están los dos: la regla `gte` rechazaba un parámetro con solo máximo («Hasta 200»).
- `database/data/laboratorio-inicial.json` tiene 133 análisis (los 4 de H. pylori se infirieron de la hoja de indicación, donde no se leían bien) con sus parámetros, unidades, valores de referencia para adultos y preparación. Los valores son los de referencia más usados (MedlinePlus, Mayo Clinic Laboratories, insertos de los fabricantes), recopilados sin consulta en línea: dependen del equipo y los reactivos, y **el bioanalista de la clínica debe validarlos**. En FSH, LH, estradiol y estrógenos el rango de mujeres es el de la fase folicular; en progesterona, el de la fase lútea.
- Los análisis repetidos en la lista de la clínica se cargaron una vez, en la primera categoría donde aparecen (p. ej. Hierro y B12 en Pruebas Especiales, no en Hematología; los anticuerpos de hepatitis A, toxoplasma, rubéola y dengue en Pruebas Especiales, no en Pruebas Virales).
- `cemerog:import-lab-catalog` los carga sin precio, salta lo que ya existe y crea las categorías que falten.

**Consecuencias:** se corre una vez en producción (ver `DEPLOYMENT.md`). Con más de 6 categorías, el catálogo filtra con una lista en vez de pestañas.

## ADR-035: Módulo de gastos

**Contexto:** la clínica solo tenía el retiro de caja (monto y motivo) para registrar lo que paga. Quiere un módulo de gastos, sin impuestos por ahora (ni NCF, ni ITBIS, ni 606), sin comprobante adjunto y sin cuentas por pagar: todo gasto se registra ya pagado.

**Decisión:**

- `expense_categories` (con 10 categorías iniciales que la clínica puede renombrar, ordenar, agregar y eliminar si no tienen gastos) y `expenses`: fecha, categoría, descripción, monto en centavos, forma de pago (efectivo de caja, transferencia, cheque, tarjeta), suplidor de la lista o nombre libre, referencia y nota. Las columnas de anulación quedan listas para el siguiente PR.
- **Efectivo de caja:** el gasto es de hoy y crea un retiro en el turno abierto del usuario (o en cualquiera, si es administrador), con el motivo «Gasto · categoría · descripción». Así el cuadre ya lo descuenta, sin registrarlo dos veces, y no se puede gastar más del efectivo disponible.
- **Permisos:** `module.gastos.access` (administrador, caja, secretaria) y `gastos.administrar` (administrador): otras formas de pago, fechas pasadas y categorías. Sin él solo se registra efectivo del propio turno.
- **Corregir y anular:** quien lo registró lo corrige el mismo día (categoría, descripción, pagado a, referencia, nota); después, solo el administrador. La forma de pago no cambia, ni el monto si fue en efectivo: se anula y se registra de nuevo. El administrador también corrige monto y fecha de los demás. Solo él anula, con motivo: el gasto queda en la lista tachado y no suma. Anular un gasto en efectivo borra su retiro (el efectivo vuelve al turno) mientras el turno esté abierto; con el turno cerrado no se anula, para no cambiar un cuadre ya hecho.
- **Reporte:** la misma pantalla muestra, para el periodo y los filtros, cuánto se gastó por categoría mes a mes (sin anulados), y exporta a Excel (openspout, ADR-032) dos hojas: «Gastos» (todos, con los anulados marcados) y «Por categoría».
- Medicamentos e insumos siguen entrando por Entrada de mercancía.

**Consecuencias:** al desplegar hay que correr `cemerog:sync-permissions` para crear los permisos nuevos.

## ADR-036: Persona sin registro para «Solo análisis»

**Contexto:** quien viene de afuera solo a hacerse análisis o imágenes no quiere (ni necesita) registrarse como paciente con cédula, teléfono y fecha de nacimiento. La clínica pide poner solo el nombre y la edad.

**Decisión:**

- En Registro › «Solo análisis o imágenes» hay un modo **«Persona sin registro»**: nombre, edad y sexo (el sexo elige el rango de referencia de mujer en los resultados, ADR de rangos por sexo).
- Por dentro es un paciente marcado `is_walk_in`, con documento «no tiene» (código generado), el nombre completo en `first_names` y la fecha de nacimiento calculada desde la edad (hoy menos los años). Así la orden, la factura, la caja, el cuadre, los resultados y el portal funcionan igual, sin hacer opcional `patient_id` en todas esas tablas.
- Es **solo para esa orden**: `Patient::registered()` la deja fuera del listado de Pacientes, de la búsqueda de pacientes (Registro, Citas, Consulta, Emergencia…) y de la búsqueda por documento. Si vuelve, se escribe de nuevo. Laboratorio e Imágenes sí encuentran sus órdenes por el nombre.
- No se permite para consulta ni emergencia: esas registran al paciente.

**Consecuencias:** la edad es la que dijo la persona; su fecha de nacimiento es aproximada. Si un día pasa a consulta, se registra como paciente nuevo.

## ADR-037: Venta de medicamentos en mostrador

**Contexto:** la clínica quiere vender medicamentos del almacén a quien llegue, desde un recuadro en Inicio, sin pasar por Caja.

**Decisión:**

- Permiso `farmacia.vender` (administrador, secretaria, caja). Se venden solo **medicamentos** activos, con existencia, con precio y no vencidos; los insumos siguen siendo de uso interno.
- **Se cobra en el momento**, completo, en el turno de caja abierto de quien vende (el mismo control que un cobro en Caja). Todo o nada: si no hay turno o falta existencia, no se descuenta nada.
- La venta es una **factura del área «Farmacia»** (cargos tipo `farmacia`, con el producto como `source`), ya pagada y con su recibo, a nombre del comprador o «Venta de mostrador». El comprador es una persona sin registro (ADR-036) sin sexo ni fecha de nacimiento: `patients.sex` pasa a admitir nulo, solo para estas ventas. Siempre va aparte de la cuenta del día de un paciente.
- **Anular** una venta (primero el recibo, luego la factura) devuelve la existencia al almacén y deja la cuenta anulada: no se vuelve a facturar.
- En Facturas y en sus reportes la venta se filtra por el área «Farmacia».

**Consecuencias:** al desplegar hay que correr `cemerog:sync-permissions`. El almacén guarda un solo lote y vencimiento por producto: se bloquea lo vencido, pero no se elige lote. Que la clínica confirme ante Salud Pública el permiso para vender medicamentos al público y las recetas que exigen algunos.
