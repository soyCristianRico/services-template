<laravel-boost-guidelines>
=== .ai/blade rules ===

# Blade views

- **No `@php` in a view.** The logic lives in the component and the view only lays it out:
  a Livewire component works it out in a `#[Computed]` property (or a method); an anonymous
  Blade component receives its data ready as props, or becomes a class component
  (`php artisan make:component`) when it needs logic of its own.
- The same goes for type checks and `match` blocks repeated through a view: move them to the
  component, or to the enum when two screens ask the same question.
- `tests/Unit/BladeViewsTest.php` fails on any new `@php`. The views that already had one when
  the rule arrived are listed there, and the list only shrinks: when you touch one of them, move
  its logic out and take it off the list (the test also fails if a listed view no longer has it).

=== .ai/livewire rules ===

# Livewire v4

## Component Namespaces
- `pages::` → `resources/views/pages/`
- `layouts::` → `resources/views/layouts/`

## File Naming
- `⚡` prefix indicates Livewire component (SFC or MFC)
- `pages::users.edit` → `resources/views/pages/users/⚡edit.blade.php`

## Full-Page Routes
```php
Route::livewire('/posts/create', 'pages::post.create');
```

## Creating Components
- `php artisan make:livewire pages::post.create` → SFC (single-file)
- `php artisan make:livewire pages::post.create --mfc` → MFC (multi-file, same folder)

## Authorization
- **NEVER** put authorization in `mount()` method with `Gate::authorize()`
- Authorization is handled at route level using `->can()`:
```php
Route::livewire('/posts/create', 'pages::post.create')
    ->can('create', Post::class);

Route::livewire('/posts/{post}/edit', 'pages::post.edit')
    ->can('update', 'post');
```
- The route parameter name (e.g., `'post'`) must match the model variable in `->can()`

## Deferred Loading (Skeleton Pattern)
Use `wire:init` + `$loaded` flag to show skeletons while heavy data loads. This makes `wire:navigate` transitions feel instant.

**Note:** `Route::livewire()->defer()` is documented in Livewire v4 docs but NOT available in v4.2.x. Do not use it.

### Pattern
```php
// In the component PHP:
public bool $loaded = false;

public function loadContent(): void
{
    $this->loaded = true;
}
```

```blade
{{-- Root element with wire:init --}}
<div wire:init="loadContent">
    {{-- Header, breadcrumbs, filters render immediately --}}

    @if(!$loaded)
        {{-- Skeleton using flux:skeleton components --}}
        <flux:skeleton.group animate="shimmer">
            <flux:skeleton.line />
        </flux:skeleton.group>
    @else
        {{-- Real content (heavy queries only execute when $loaded is true) --}}
    @endif
</div>
```

### Rules
- Gate ALL heavy `#[Computed]` property access behind `@if($loaded)` — they are lazy-evaluated, so if not accessed in the template, they don't execute
- Use `flux:skeleton` components (`flux:skeleton.group`, `flux:skeleton`, `flux:skeleton.line`) with `animate="shimmer"`
- Match skeleton spacing to real content spacing (e.g., if parent has `space-y-8`, skeleton group needs `class="space-y-8"`)
- Reusable skeleton: `<x-admin.product-list-skeleton :rows="6" />`

## File Uploads
- Livewire does NOT remove a temporary upload when you are done with it. It only purges `livewire-tmp` files older than 24 hours when the next upload finishes, so the last batch stays on disk for good (Marfinques: 223 MB of forgotten camera originals).
- **Once an upload is handled — stored, imported or read — delete its temporary file**, in the same method. Copying it or handing a copy to the media library leaves the original behind.

```php
foreach ($this->newImages as $image) {
    // ...store it...
    $image->delete();
}

$this->newImages = [];
```

- Test it: assert no file is left in `FileUploadConfiguration::path()` on `FileUploadConfiguration::storage()`, ignoring the `.json` sidecar Livewire keeps next to each upload until its own purge.

## Public Properties
- A request can rewrite any public property, whether or not the view binds it. The snapshot checksum protects the snapshot, not the `updates` sent beside it, and scanners now post arrays to every property they find (Marfinques: `__($label)` crashing on a rewritten `$interestOptions`).
- **Mark `#[Locked]` every public property no input binds**: IDs, models, what a parent passes in, URLs, flags only the server sets.

```php
#[Locked]
public ?string $redirectTo = null;

#[Locked]
public array $interestOptions = [];
```

- A property with `wire:model` is user input, and its type is not validation: validate it in the action.
- `#[Locked]` does not replace authorization: the action still checks access to whatever it touches.
- Never keep a secret in a public property: the snapshot travels to the browser.
- Test it: `->set('redirectTo', 'https://example.com')` throws `CannotUpdateLockedPropertyException`. `ruklab/toolkit` does not email that exception, so a `wire:model` on a locked property only fails in the browser: cover the form with a test that sets each bound field.
- An enum property is the exception: Livewire casts the posted value with `::from()` before it checks `#[Locked]`, so the same test with an array throws a `TypeError` («… array given», from `EnumSynth`), not `CannotUpdateLockedPropertyException`. The property is still safe and `ruklab/toolkit` does not email it; a scanner causes it (nitsegur, 29/11/2026). Do not change the property for it.

## Form Classes
- Location: `app/Livewire/Forms/{Module}/` → e.g., `app/Livewire/Forms/Users/UserForm.php`
- Form handles: validation (`rules()`, `messages()` or `#[Validate]` attrs), form state (public properties), save methods (`save()`, `autoSave*()`)
- Component handles: authorization (`$this->authorize()`), UI state (modals), toasts/notifications
- Template binding: `wire:model="form.title"`

## Services
- Location: `app/Services/{Module}/` → e.g., `app/Services/Users/UserService.php`
- Use Form for: simple CRUD, field updates, validation
- Use Service for: multi-model operations, notifications, events, transactions, workflow transitions
- Pattern: Form validates and delegates to Service for complex logic

=== .ai/helpers rules ===

# Helpers

## Numbers (European format: dot=thousands, comma=decimals)
- `formatNumber(1500)` → "1.500"
- `formatNumber(1500.25, 2)` → "1.500,25"
- `formatPercentage(25.5)` → "25,50%"

=== .ai/database rules ===

# Database

MariaDB in local, MySQL in production — same engine family, so a migration that
runs locally runs on the deploy. What still bites is the set of limits and
behaviours MySQL enforces and that are easy to write past. Check these before
writing schema.

The one place the two genuinely diverge is **JSON columns**: MariaDB's `JSON` is
`LONGTEXT` with a CHECK constraint, MySQL's is a native type. Anything leaning on
JSON functions is unverified until it runs on the real thing.

## Index key length

InnoDB caps a key at **3072 bytes**, and under `utf8mb4` every character costs
4 bytes — so a plain `string()` column is `VARCHAR(255)` = **1020 bytes** inside
an index. Three of them in one composite index already leaves almost no room.

- **Size string columns to what they hold.** A column backed by an enum needs
  `string('modality', 32)`, never the default 255. This is the fix, not index
  prefixes.
- **Add up the bytes before adding a composite index**: 4 × length for
  char/text columns, 8 for ints and datetimes.
- A `unique()` is an index too, and so is every `index()`.

## `timestamp` ends in 2038

A `timestamp` column cannot hold a date past **2038-01-19**; MySQL rejects it
with *Incorrect datetime value*. Fine for `publish_at` and friends, but never
put a far-future sentinel date in a factory or a test — use
`now()->addMonths(3)`. Reach for `datetime` if a column genuinely needs to go
further.

## DDL is not transactional

A migration that fails halfway leaves the earlier statements applied and the
migration unrecorded, so the next deploy re-runs it from the top and dies on the
first statement that already happened.

Any migration doing several DDL steps has to be **re-runnable**: guard with
`Schema::hasColumn()`, and check `Schema::getIndexes($table)` before dropping or
creating an index.

## `->change()` drops what you do not restate

Modifying a column replaces its whole definition. Any attribute left out —
default, nullable, length — is gone. Restate the full definition every time.

## Indexes block column changes

Renaming or dropping a column that belongs to an index needs the index removed
first, and recreated afterwards.

## The test suite runs on MySQL too

`phpunit.xml` deliberately pins **no** connection, so the database comes from
`.env.testing` — which points at MySQL, on its own `{project}_test` database
because `RefreshDatabase` wipes it on every run. `.env.testing` is tracked in
git (only `.env`, `.env.backup` and `.env.production` are ignored), so a fresh
clone has working tests without configuring anything.

**Laravel REPLACES `.env` with `.env.testing`; it does not merge them.** So it
has to be a complete env file, `APP_KEY` included, or every test dies with
`MissingAppKeyException`. Build it from `.env.example` — which is also why it
holds no real credentials and can live in git.

The point is coverage, not tidiness: the suite has to run on the same engine
family as production or it cannot catch any of the limits above. In the webs,
`new-site.sh` creates both databases and writes both env files, so a new site
starts out this way. app-template starts on in-memory SQLite so a bare clone
runs; point `.env.testing` at a `_test` MySQL database as soon as the app has
its own.

## A cascade deletes rows, not files

`cascadeOnDelete` is enforced by the database, and the database knows nothing
about Eloquent. Deleting a parent removes the children with one statement and
**no model event fires for them** — no `deleting`, no observer, and none of the
cleanup those hooks exist to do.

That is invisible while a child holds only columns. It bites the moment a child
holds a **file**: a media-library collection, or a path to something on a private
disk. The row disappears, the file stays, and nothing left in the database names
it. Nobody notices, because the only symptom is a disk that grows.

**When the child owns files, delete the children through Eloquent from the
parent's `deleting` hook.** Leave the foreign key as it is — it stays as the
backstop for anything that reaches the table another way.

```php
protected static function booted(): void
{
    static::deleting(function (Project $project): void {
        $project->documents->each->delete();
    });
}
```

The same reasoning applies one level down: a model that stores its own file on a
disk deletes it in its own `deleting` hook, so it cleans up however it is
deleted — from the admin, from a command, from a parent, or from tinker. Put the
cleanup on the model rather than at the call site; a rule that lives in one
button is a rule that holds until the second button.

The cheapest way to know whether this applies: **does deleting this row leave
bytes on a disk?** If yes, it needs a hook and a test that asserts the file is
gone, not just the row.

## Migrations

- One concern per migration, and always a working `down()`.
- When a scale or a meaning changes, migrate the stored values in the same
  migration as the column (e.g. a 0-5 score moving to 0-10 doubles its rows),
  and check the precision still fits: `decimal(2, 1)` cannot store `10.0`.
- Verify by running the migration, rolling it back and running it again. The
  rollback is where a missing `down()` or a forgotten index shows up, and the
  re-run is where a non-re-runnable migration shows up.

## Seeders never use Faker

Seeders also run on servers — the demo of an app, the starting data of a site —
where `composer install --no-dev` leaves Faker out. A seeder must not call `fake()`, `fake()->…` or any factory (a factory's
`definition()` runs Faker even when every attribute is overridden). Write the demo
data by hand — realistic, explicit values — and create the rows with the model
(`forceCreate` for guarded columns such as `role`). Factories stay for tests only.

## What goes inside a transaction

A transaction makes a set of writes all-or-nothing. Two things break that
promise without any error to show for it.

- **A job, mail or notification queued inside a transaction can run before the
  commit.** The worker reads the row as it was, decides there is nothing to do,
  and the work is lost silently. Queue it after the commit: an observer
  implements `ShouldHandleEventsAfterCommit`, a job `ShouldQueueAfterCommit`, or
  the dispatch calls `->afterCommit()`. Cierzo lost the Holded invoice of four
  card payments out of seven in one morning this way.
- **A secondary call to an outside service does not belong in the transaction
  that records something already done.** A webhook reporting a payment records
  the payment; giving campus access, syncing a CRM or sending an email comes
  after, with its own `try`/`catch` and a logged error. Inside the transaction,
  that service's failure rolls back a payment the provider already took, and the
  provider retries an event that can never succeed. Cierzo left thirteen paid
  fees pending because the campus answered "already enrolled".

Test both: assert nothing is queued until the transaction commits, and that the
record survives when the outside service throws.

=== .ai/mcp rules ===

# MCP tools

## Parameters

- The site's MCP server registers `Toolkit\Mcp\CallToolRejectingUnknownParameters` in its
  `boot()`. Every call is checked against the tool's `schema()` before the tool runs: an
  argument the schema does not declare is refused by name ("did you mean ...?") and nothing
  runs. Without it, `laravel/mcp` drops the argument and the call still reports success
  (ruklab, 6/11/2026: a task created from a template with `target_date` came out with no date).
- So a tool never reads, validates or `prohibited`s an argument it does not declare: the
  caller can no longer send one. To keep a field out of reach, leave it out of `schema()`.
- When callers keep reaching for a name the tool does not use (`tab` for `sheet`), implement
  `Toolkit\Mcp\SuggestsParameterAliases` so the error points to the right one.
- A new MCP server registers the method in its own `boot()`, like the existing one.

## Tests

- A test for a field the tool must not take sends it and expects it refused:
  `->assertHasErrors(['Unknown parameter: "price"'])`, then asserts nothing changed.
- `schema()` runs on every call now, as it does for `tools/list`: a schema that throws
  breaks every call to that tool. Cover it with a test that describes every tool on the
  server (`app($tool)->toArray()`).

## Instructions and descriptions

- Claude Code cuts a server's instructions after about 4 KB and drops the rest silently: the
  model never reads it (ruklab, 8/12/2026: 82 KB of instructions, cut halfway through the CRM
  section). Keep the server's `$instructions` under 4 KB: what the server is for, the rules
  every tool shares, and one line per group naming the tool to start with.
- Everything a tool needs explained goes in that tool's `$description`; the rules of a whole
  group go in the group's entry-point tool (usually its `list-*`), with a short pointer from
  the others. A description is read when the tool is used, so it costs nothing up front.
- Cover it with a test that fails when the instructions reach 4 KB:
  `(new ReflectionClass(AppServer::class))->getDefaultProperties()['instructions']`.
- Before adding a tool, check whether an existing one can take a parameter instead: the same
  action over another source is one tool with a `source` or `engine` parameter. Every tool's
  name travels in every request.

=== .ai/git rules ===

# Git

- Commit only when the user explicitly asks.
- Commit to the current branch (usually `main`). Do NOT create a new branch for
  commits unless the user explicitly requests it.

## A push is a deploy

- A push to `main` goes to production on its own: the server deploys on every push.
  There is no separate deploy step to ask about.
- So when the user approves a change ("adelante", "súbelo", "haz commit"), commit **and
  push** in the same step. Do not stop to ask whether to push.
- The push is the release: run the affected tests and `composer run format` before it,
  and say in the reply that it is on its way to production.
- Exception: the commits `sync-guias.sh aplicar` leaves in every project are never pushed
  together — pushing them all at once brings the deploy server down. Each project takes them
  up with its own next push.

=== .ai/styling rules ===

# Styling

## Public headings (type scale)

- Public page/section headings use `<flux:heading level="1|2|3">` with NO size or
  `text-*`/`font-*` classes. The brand type scale lives in ONE place:
  `resources/css/app.css`, scoped to the public site.
- Level mapping: `1` = page/hero title (one `<h1>` per page), `2` = section title,
  `3` = card / sub-item title.
- Why it works: `flux:heading` with a `level` renders a semantic
  `<h1|h2|h3 data-flux-heading>` but applies `text-sm`/`font-medium` by default.
  The rules in `app.css` (`[data-public-site] h1[data-flux-heading]`, …) beat
  those by specificity and are UNLAYERED, so no `!important` is needed.
- Scope: the `data-public-site` attribute is on the public layout `<body>`. The
  admin uses another layout and keeps Flux's compact heading defaults.
- A `flux:heading` with `size` but no `level` renders a `<div data-flux-heading>`
  and is NOT restyled — use `size=` for form/modal/banner headings that should
  stay compact.
- To change a heading size, edit `app.css` (single source of truth). NEVER add
  per-heading `text-*!`/`font-*!` utilities.

## NEVER write a raw `<h1>`–`<h6>` in a template

Always `<flux:heading level="…">`. The temptation shows up with **region labels**
— "Filtros", "Tabla de contenidos", the footer column titles: you want the
semantic `h2` without the 48px section scale, so you hand-roll `<h2 class="text-sm
font-semibold">`. That takes the heading out of the system and leaves it behind on
the next scale change.

The right way is a named variant: `<flux:heading level="2" class="heading-label">`,
with the size in `app.css` next to the rest. Same pattern for any other role that
needs its own size — `.heading-compact` (H2 inside a panel), `.heading-subsection`,
`.heading-mini`.

**The one legitimate exception** is markup that arrives inside a record's stored
HTML (`{!! $page->body !!}`, a blog body). That is *data*, not template, so it
cannot be a Blade component: it is styled through the site's prose class (`.prose-cierzo` in cierzo-formacion). If a stored body
turns out to contain cards or stat tiles rather than prose, the fix is to model
those sections properly in Blade — not to keep bending the prose rules, because one
size cannot serve a 40px figure and a 20px card title at once.

## Admin type scale

- The admin reads at Flux's own scale — inputs, tables and badges are built around
  it. Do NOT push single components off it with unlayered `font-size` rules on
  the `data-flux-*` hooks: they beat every Tailwind utility, so a deliberate
  `text-xs` label silently ends up at body size.
- If the whole admin ever has to read larger, change the root font size once (`html`), so text,
  controls, padding and icons grow together.
- Headings: `<flux:heading size="xl">` for a page title (see `x-admin.page-header`),
  `size="lg"` for a form section. No per-heading `text-*` utilities.
- Screen layout criteria (lists, forms, widths, save bar) live in `ui.md`.

## Public pages on a phone

- **A grid or flex column that holds a form, a long button or a select carries `min-w-0`.**
  A grid item does not shrink below its content by default, so one line that cannot wrap
  stretches the column past the screen and the whole page scrolls sideways. Seen in
  cierzo-formacion, 19/11/2026: the contact form column and the oposición chooser cards, both
  at 450 px wide on a 375 px phone.
- **A button whose label can be long wraps it:** Flux buttons never break their text, so add
  `h-auto! min-h-[…] py-3 whitespace-normal!` («Diputación Provincial de Zaragoza (DPZ)»).
- **Card padding steps down on a phone** (`p-6 sm:p-8`): 32 px on each side of a card inside a
  24 px page gutter leaves too little room for a two-word label.
- **Check every public page at 390 px** before calling a public change done, comparing
  `scrollWidth` with `clientWidth` (how in Orca: `ui.md`, «Móvil»).

=== .ai/refactoring rules ===

# Refactoring

- NEVER create `*Refactored.php`, `*New.php` or `*V2.php` files
- Always modify the original file in-place
- Extract auxiliary classes if needed, adapt the original to use them

=== .ai/formatting rules ===

# Formatting

- Run `composer run format` before completing any task (Rector + Pint)
- Add imports manually, the formatter organizes them automatically
- Fallback: `vendor/bin/pint`

## Language
- **Conversation**: with Cristian, always Spanish, even when the skill or the reference being followed is written in English.
- **Code**: comments, documentation, commit messages, variable names, function names, class names → English
- **User-visible text**: labels, titles, buttons, placeholders, error messages, toasts, enum labels → Spanish
- This includes Blade templates, Livewire components, and any text shown in the UI
- The spec and the client speak Spanish, the code does not: translate every business term once, in the spec's glossary, and use only that English name in models, tables, columns, routes, enums (case names included) and tests. Never carry a Spanish word from the spec into an identifier.
- Enum `label()` methods should return Spanish text (e.g., "Borrador" not "Draft")
- Flux's own texts go through `__()` («No results found», «Previous month», «Remove file»…) and come
  out in English unless `lang/es.json` translates them. Keep every one of them there, and keep
  `tests/Unit/FluxTranslationsTest.php` (copy it from app-template): it reads Flux's texts and fails
  when a Flux update brings a new one untranslated. Seen in gestiona-tu-restaurante, 16/11/2026: 80
  of them were missing.

=== .ai/gotchas rules ===

# Gotchas

Trampas que ya han costado tiempo. Antes de depurar algo raro, mira aquí.

- **Clases de Tailwind nuevas** no existen en el CSS hasta `npm run build` (o
  `npm run dev` en marcha). Un `w-72` que no se aplica suele ser esto.
- **Imports que se pierden:** el formateador borra un `use` que todavía no se usa.
  Añade el `use` y su uso en el mismo cambio, o escribe el nombre completo.
- **Partials de Blade** (`@include`) no heredan los `use` del componente: nombra los
  enums con su ruta completa.
- **Flux:** `wire:model` en un campo y `x-on:click` en su botón van en el mismo
  elemento. Un tooltip dentro de `<flux:label>` abre el campo al hacer clic.
- **Herramientas de escritorio:** `cat >` sobre un fichero existente lo vacía. Comprueba
  antes si existe.
- **SQLite:** al quitar una columna con índice, quita primero el índice.
- **Tests que dependen de la fecha de hoy** pueden fallar un día y pasar al siguiente:
  fija la fecha con `Carbon::setTestNow()`.
- **Columna de fecha sin cast:** llega a la vista como texto y `->format()` da un 500,
  solo en las filas que tienen valor (un `*_sent_at` que rellena una integración). Cada
  columna `date`, `datetime` o `timestamp` lleva su cast en `casts()`.

## Blade y Livewire

- **Las directivas de Blade (`@js`, `@json`, `@lang`, `@can`…) no se procesan dentro de los atributos de una
  etiqueta de componente** (`<flux:button x-on:click="copy(@js($x))">`): al navegador le llega el texto literal y
  el botón no hace nada, sin ningún error en el servidor. Pasa el valor con `data-value="{{ $x }}"` y léelo en
  Alpine con `$el.dataset.value`, o con un atributo enlazado (`:atributo="..."`). En un elemento HTML normal
  (`<section x-data="{ open: @js($x) }">`) sí funcionan.
- **Un `#[Computed]` guarda su valor** durante la petición. Tras cambiar lo que lee, `unset($this->nombre)`; si
  no, la vista enseña el valor de antes.
- **Comillas simples dentro de un atributo de una etiqueta de componente**, junto a un `{{ }}`
  (`<flux:button x-on:click="$wire.set('campo.{{ $i }}', '', false)">`), rompen la compilación de la vista con
  un error de sintaxis que no señala esa línea («unexpected token endif»). Usa un `<button>` HTML normal para
  ese botón, o pasa el valor por `data-*`. Visto en gestiona-tu-restaurante, 14/11/2026.
- **Probar la pantalla en el navegador**, no solo con tests: un test que comprueba el estado del servidor no
  demuestra que un botón, un copiar o un Alpine funcionen. Un fallo de atributo como el de arriba pasa los tests.
- **Probar con otra cuenta en el navegador del dueño: en `localhost`, no en `127.0.0.1`.** El navegador no
  separa las cookies por puerto, y la de «Recordarme» de Laravel (`remember_web_…`) se llama igual en todas las
  apps: cerrar sesión en `127.0.0.1:8151` la borra para todas las apps que el dueño tenga abiertas en
  `127.0.0.1`, y le echa de ellas. `localhost` es otro sitio para el navegador. Visto en gestiona-tu-restaurante,
  20/11/2026: probando con la cuenta de Selección, Cristian perdió la sesión de insolen (`127.0.0.1:8010`).
- **Los componentes Livewire probados directamente se saltan el `->can()` de la ruta.** Para comprobar que un
  miembro no puede, llama a la acción (`->call('hacer')->assertForbidden()`) o pide la ruta con `get()`.

- **Un `<script src="...">` dentro de `@script` no se descarga nunca.** `@script` solo ejecuta el JavaScript
  escrito dentro; el navegador no pide el fichero y no hay ningún error. El script externo va en `@assets`
  (Livewire lo carga una vez) y el código que lo usa, en `@script`, esperando a que exista. Visto en
  gestiona-tu-restaurante, 17/11/2026: el Turnstile del formulario de candidatura no se pintaba y en producción
  se rechazaban todas las candidaturas. Los tests pasaban porque simulaban el verificador.

## Formularios públicos (candidaturas, contacto, reservas)

Un fallo aquí no avisa: quien no puede enviar se va, y solo se nota porque no llega nada.

- **Antes de anunciarlo, un envío de verdad en producción**, en el navegador y con la protección contra bots
  activa: debe aparecer en la pantalla del equipo. Luego se borra. Los tests no lo sustituyen.
- **En local, Turnstile con las claves de prueba de Cloudflare** (`TURNSTILE_SITE_KEY=1x00000000000000000000AA`,
  `TURNSTILE_SECRET=1x0000000000000000000000000000000AA`, siempre pasan): sin claves el widget no sale y no
  se prueba nada.
- **Turnstile con el tema de la página, nunca `auto`** (`data-theme="light"` o `"dark"` en el widget, `theme:` en
  `turnstile.render`, según diga el DESIGN.md): por defecto sigue el modo del móvil, y en uno en modo oscuro sale un
  recuadro negro en una página clara. Visto en el login de ruklab, 08/12/2026.
- **El token de Turnstile vale una vez y caduca a los 300 s.** Se comprueba al final, cuando el resto del
  formulario ya es válido: comprobarlo antes lo gasta en un envío con un error y el siguiente intento falla
  siempre. Si Cloudflare lo rechaza, se reinicia el widget (`turnstile.reset`), y el widget renueva el token
  solo al caducar (`refresh-expired: 'auto'`, con `expired-callback`).
- **El límite de envíos por IP cuenta solo los que salen bien.** Si cuenta los intentos, quien corrige un
  error y reintenta se queda bloqueado («demasiados envíos») sin haber enviado nada.
- **Un fichero adjunto se comprueba en el navegador antes de subirlo** (tamaño y tipo): uno que pasa del
  límite de nginx no llega a Livewire, que solo puede decir «no se pudo subir». El servidor lo vuelve a
  comprobar igual, por el contenido.

## Tests

- **`$this->artisan()` dos veces en el mismo test reutiliza la misma instancia del comando**: un array de estado
  de la clase sobrevive a la segunda llamada. Reinicia el estado al principio de `handle()`.
- **El guard de autenticación recuerda al usuario dentro de un test.** Tras revocar un token o cerrar sesión,
  `$this->app['auth']->forgetGuards()` antes de la siguiente petición, o el test ve un usuario que ya no existe.
- **Tras un `->call()` de Livewire, la respuesta es JSON y las tildes salen escapadas** (`N\u00f3mina`):
  `assertSee('Nómina')` o `assertSeeInOrder([...])` fallan aunque la pantalla esté bien. Comprueba el estado
  (`->get('propiedad')`) o usa textos sin tilde en esa aserción. En la primera carga (`test()` o `get()`) sí se
  ven tal cual.
- **`Http::fake([...])` casa en orden de registro:** un patrón general puesto antes se come a los específicos de
  después. Y lo que no casa sale a internet de verdad: `Http::preventStrayRequests()` en todo test que toque la red.

## Despliegue

- **Vistas compiladas y despliegue sin caída:** las vistas compiladas, también las que Livewire genera de los
  componentes `⚡`, van dentro de cada release, en `bootstrap/cache/views`. Lo hace `ruklab/toolkit` mientras el
  proyecto no fije otra ruta: no se vuelven a llevar al `storage` compartido. Allí la ruta no cambia de una
  versión a otra, y pasaban dos cosas:
  - La release nueva servía lo que había compilado la anterior. Con OPcache optimizado, PHP-FPM seguía dando la
    pantalla vieja aunque el código estuviera desplegado (demo de gestiona-tu-restaurante, 14/11/2026).
  - Borrarlas en el deploy dejaba sin su vista a las peticiones en curso: `File does not exist at path
    …/views/livewire/views/…`, un minuto después de cada push (ruklab.app, GrowthFaro y MakerGuia, noviembre de
    2026).

  Por eso el script de deploy no lleva `view:clear` ni `rm -rf storage/framework/views/livewire`. Si el de un
  proyecto todavía los lleva, se quitan con el push que actualiza el toolkit, nunca antes (paso 5 del SOP PIN010).
- **Lo que la app necesita del servidor y no instala el deploy:** el deploy instala composer y npm, pero no los
  paquetes del sistema. Chrome (Browsershot y puppeteer, para PDFs, portadas o capturas) necesita librerías del
  sistema como nss, atk y gbm. Lo mismo pasa con cualquier binario que la app llame (ffmpeg, imagick, poppler…).
  Los tests no lo detectan, porque simulan Browsershot o corren en tu máquina, que sí las tiene. La funcionalidad
  falla solo en producción y nadie se entera hasta que un usuario lo intenta.
  - La primera vez que un proyecto usa algo así, se comprueba **en el servidor de producción** antes de dar la
    tarea por terminada: se genera un PDF o una captura real desde el servidor (`php artisan tinker` con el
    servicio de la app) y se mira que sale (un PDF empieza por `%PDF-`).
  - Si Chrome no arranca con `error while loading shared libraries`, se ve qué falta con
    `ldd /home/forge/.cache/puppeteer/chrome/*/chrome-linux64/chrome | grep 'not found'`, y se instala con la receta
    de Forge «Instalar librerías de Chrome para puppeteer». Un servidor nuevo de Forge no las trae.
  - Lo mismo al subir puppeteer de versión: el deploy descarga otro Chrome, y hay que repetir la comprobación.
  - Visto en app.insolen.com, 22/11/2026: los PDF nunca habían funcionado en producción, porque a su servidor le
    faltaban 11 librerías de Chrome, y los tests pasaban.

=== .ai/php rules ===

# PHP

## Visibility
- Use `protected` instead of `private` for methods and properties

=== .ai/ruklab-connector rules ===

# Ruk Lab connector

A site exposes its content to Ruk Lab in two independent ways:

- Its own native MCP server (`app/Mcp/Servers/` — `ServicesServer`, `RentalServer`,
  `DirectoryServer`…, tools under `app/Mcp/Tools/{Module}/`), reached at `/mcp/{name}`
  (see `routes/ai.php`) with Sanctum/Passport auth.
- The `ruklab/connector` package (`config/ruklab.php`), reached at `/ruklab/v1` with a
  bearer token, consumed by Ruk Lab's own CRM through `ProjectCmsIntegration` and its site
  tools (list-site-content, get-site-content, etc.).

They do not sync with each other. A content type or field registered on one does not
automatically appear on the other — this is how `noticias` in cierzo-formacion shipped with
full native MCP tools while staying invisible to Ruk Lab's site tools, since nobody had added
it to `config/ruklab.php`.

## When adding or changing a content type or field

Check both, and update whichever apply:

1. **Native tools** (`app/Mcp/Tools/{Module}/`, registered in the site's server) — for this
   site's own assistant-facing operations.
2. **`config/ruklab.php`** (`ContentType::make(...)`, extra fields via `extra: [...]`) — for
   Ruk Lab's CRM to read/list/edit it. A field outside `ContentType::KNOWN_FIELDS` (title,
   content, excerpt, slug, meta_title, meta_description, author, published_at) needs an
   `ExtraField` entry under `extra`, not `fields`.

After touching `config/ruklab.php`, run `tests/Feature/Config/RuklabConnectorTest.php` — it
asserts every registered type maps to real, fillable, existing columns.

=== .ai/web-publica rules ===

# Public site

What only applies to a site with public pages. The admin follows `ui.md`.

## `wire:navigate` only behind the login
- **The public site never uses `wire:navigate`**: no links, and no `navigate: true` in a
  redirect (thank-you pages included). Every public page is a normal page load.
- Use it in the admin and other logged-in areas, where it makes the app feel faster.
- Why: with `wire:navigate` only the `<body>` changes, so whatever starts once per page
  load stops on the second page. Third-party embeds go blank (rukops, 13/11/2026: the
  TidyCal calendar on `/contacto` stayed empty when you came back to it), and GTM tags fired on
  "All pages" (Meta, LinkedIn, a conversion on the thank-you page) count only the first page.
  The speed gain does not make up for that on a marketing site.

=== .ai/ui rules ===

# UI criteria

Decisiones ya tomadas en pantallas reales. Valen para toda pantalla de gestión: una app entera, o
el admin de una web (`/admin`, `layouts.admin`), que muchas veces acaba siendo una app más (alumnos,
cobros, matrículas en cierzo-formacion). La web pública sigue `styling.md`.
`/app-build-screen` las aplica al construir y `/app-review-screen` las contrasta al repasar.

Los componentes que las implementan se nombran aquí sin prefijo. Viven en
`resources/views/components/app/` en una app (`x-app.search-input`) y en
`resources/views/components/admin/` en una web (`x-admin.search-input`): úsalos, no los reescribas.
Si al proyecto le falta uno (`row-button`, `view-tab`), cópialo de la plantilla que lo tenga
(app-template o cierzo-formacion; `list-row`, `row-project` y `row-person`, de ruklab) a su carpeta,
para que todas las listas cambien a la vez.

### Listados

- **Filtros:** solo el buscador (`search-input`) a la vista. Todo lo demás, el
  estado incluido (salvo la vista principal, abajo), va dentro del panel «Filtros» con contador (`filter-bar`). Los
  filtros activos son chips con su ×, y «Limpiar todo» al final.
- **Vista principal por estado:** cuando un estado es la forma en que el equipo mira el
  listado (alumnos en curso, pendientes de pago o antiguos), va a la vista como selector
  segmentado (`<flux:tabs variant="segmented">`) encima de la tabla: la opción más usada por
  defecto, en la URL, y el recuento de cada una con la búsqueda y los demás filtros aplicados.
  Una sola por listado; el resto de filtros, otros estados incluidos, siguen en «Filtros».
  Escondido en el panel, un estado por defecto oculta resultados sin avisar: quien busca a
  alguien dado de baja ve «0» y cree que no existe. El recuento le dice dónde está.
  Cada opción es un `view-tab`, que pone el número aparte y en gris, sin
  paréntesis: con «En curso (4)» el número pesa lo mismo que la etiqueta.
- **Buscador de personas:** un único scope en el modelo (`matching`) que usan todos los
  listados (y las tools de MCP, si las hay). Parte el texto en palabras y exige que cada una aparezca en el nombre,
  los apellidos, el DNI, el email o el teléfono, en cualquier orden. Nunca el texto entero
  contra una sola columna: «Marta Soriano» no está en ningún campo y no sale nada. El
  teléfono se compara sin espacios ni prefijo (`+34`). Tildes y mayúsculas ya las ignora la
  collation `utf8mb4_unicode_ci`: no hace falta normalizarlas.
- **Columnas:** ordenables solo si el valor se guarda y se compara tal cual (fechas,
  importes, nombres, plazas). Sin orden en campos calculados. El orden por defecto es
  el más útil para el equipo, no el alfabético; un estado se ordena en el orden en que
  se recorre (`CASE` en SQL), no por letra.
- **Orden y filtros en la URL** (`orden`, `sentido`, y cada filtro), para poder
  compartir o recargar la vista.
- **Filas de una sola línea en el escritorio:** el nombre truncado y los datos secundarios en su
  propia columna. En el móvil no (abajo, «Móvil»).
- **Entrar a la ficha:** clic en el nombre del registro (`record-link` en la primera columna). Sin botones «Editar» ni
  «Ficha» por fila, y sin pantalla «ver» aparte de la de editar.
- **Acciones de fila a la derecha** (archivar, borrar, los tres puntos): solo aparecen al
  pasar el ratón por la fila, con el foco del teclado o mientras su menú está abierto. En
  reposo la fila enseña sus datos y nada más; en el móvil, sin ratón, se ven siempre. Todas
  pasan por `row-button` (`icon` y `label`, que es su tooltip), en una fila con `group`,
  también como botón de un `flux:dropdown`. No se escribe otro.
- **Los tres puntos, siempre verticales** (`ellipsis-vertical`), en la fila y en la cabecera de
  la ficha. Mezclar vertical y horizontal en la misma app hace pensar que son menús distintos.
  Visto en insolen, 18/11/2026: la ficha los tenía en vertical y la lista de documentos en
  horizontal.
- **Listas que configura el equipo** (niveles, áreas, puestos, centros...): se archivan, no se
  borran. Una sola acción, Archivar, que se puede deshacer; lo archivado deja de salir en los
  desplegables, quien ya lo tenía lo conserva, y la lista lo enseña plegado al final bajo
  «Archivados (n)» con su Recuperar. Ordenar es arrastrar la fila, no flechas.
- **Una pantalla de configurar no filtra:** consultar «qué hay en este centro» es un filtro del
  listado que corresponde, en su panel «Filtros». Si la pantalla de ajustes filtra, deja de
  poder ordenarse y cambia de modo sin avisar.
- **Alertas derivadas, no estados:** «vencida», «sin plaza»... se calculan desde las
  fechas y el estado que ya existen. Se guarda un estado solo si es una acción del
  equipo.

### Lo que va encima de la tabla

- **Como mucho dos líneas de controles antes de la primera fila:** el buscador con «Filtros», y
  el selector de vista. Si sale una tercera, algo está fuera de su sitio.
- **Las acciones de la cabecera del listado:** la principal («Nuevo recibo») siempre a la vista, como
  botón. Si solo hay una acción secundaria, también a la vista; con dos o más (exportar, un ajuste
  como el plazo de impago…), todas al menú de tres puntos (`record-menu`). Cifras y desgloses
  no van en ese menú: son información, no acciones, y escondidos no se leen. Van en una vista del
  listado o al pie de la tabla. Caso: Cobros de cierzo-formacion, 18/11/2026, con «Exportar a Excel» y
  «Plazo de impago» al lado del título.
- **Cada cosa se elige en un solo control.** El periodo, con «‹ Noviembre 2026 ▾ ›»: flechas
  para el mes de al lado y un desplegable con pocos meses (3 antes, 2 después) y «Todos los
  meses». Nada de botones sueltos de «Mes en curso» o «Todos». Las fechas del panel «Filtros»
  quedan para los rangos raros.
- **El contexto de la pantalla va con el título** («Cobros ‹ Noviembre 2026 ›»), no como un
  filtro más.
- **Lo que un valor por defecto deja fuera se ve con su número, donde ya se mira.** Si el mes en
  curso esconde lo atrasado, «Atrasadas» es una vista más con el recuento en ámbar, no un banner.
- **Un banner (`flux:callout`) solo para lo que pide actuar y no es un trozo del listado:** un
  cobro que ha fallado, un error de una integración, algo por configurar. Uno por pantalla como
  mucho: si todo avisa, nada avisa.
- **La selección masiva vive en la tabla:** una casilla en la cabecera (`flux:checkbox.all`
  dentro de un `flux:checkbox.group`) marca la página. «Seleccionar las N de todas las páginas»
  y las acciones en bloque aparecen solo al marcar algo.
- Caso: Cobros de cierzo-formacion, 16/11/2026. Encima de la tabla había cinco franjas (vistas,
  mes con cuatro botones, aviso de meses anteriores, «Seleccionar las 2 cuotas…») y quedaron dos.

### Resumen y fichas de consulta

Lo que se lee, no lo que se rellena: el Resumen, un panel, y los bloques de una ficha que
enseñan datos (el estado de un pedido, una reserva, de dónde vino un contacto).

- **Cada bloque en su tarjeta** (`flux:card`) con `card-header`: icono de marca, título, una línea
  de resumen y la acción del bloque a la derecha. Sin tarjeta, los bloques se leen como uno solo
  sobre el mismo fondo; con tarjetas sin cabecera, como una pila de cajas iguales. El icono dice
  qué bloque es antes de leer el título.
- **El Resumen abre con una fila de cifras** (`stat`): cuántos hay de cada cosa pendiente, cada
  una enlazada a su lista, en ámbar (`urgent`) lo que hay que perseguir. Debajo, cada lista en su
  tarjeta, y las tendencias al final.
- **Los listados no van en tarjeta:** la tabla ya es el bloque; los separan las pestañas y los
  filtros.
- Si al proyecto le faltan `card-header` o `stat`, cópialos de rental-template (o de insolen y
  cierzo-formacion, de donde salen).
- Caso: bricoteca, 23/11/2026. El Resumen y la ficha del pedido eran títulos y espacio sobre el
  mismo gris y «no se diferenciaba un bloque de otro»; insolen (fichas), cierzo-formacion
  (Resumen) y ruklab (paneles) ya lo hacían con tarjetas.

### Tablas de cifras

Resúmenes con importes o recuentos por mes, canal o grupo (un dashboard, un informe).

- **Cada columna responde una pregunta distinta.** Nada de una columna que es la suma de
  otras dos que ya están (facturado = cobrado + pendiente): repite el dato y obliga a
  leer tres números para entender uno.
- **Cabeceras en palabras del equipo**, no de contable: «Cuotas por cobrar», no
  «Pendiente»; «Temarios vendidos», no «Temarios».
- **Ni barras ni gráficos sin su cifra al lado.** Una barra suelta no dice cuánto es; en
  una tabla, lo que se lee son números.
- **Color solo en lo que hay que perseguir** (ámbar en lo que falta por cobrar de un mes
  ya pasado). Si todo tiene color, nada destaca.
- **Una fila distinta lleva una etiqueta** (`<flux:badge size="sm" color="zinc">Previsión</flux:badge>`),
  no un texto pegado con «·». Lo evidente (el mes en curso) no lleva nada: basta la negrita.

### Formularios y fichas

- **Crear:** una sola página, con secciones en orden y título de sección. Sin pasos ni
  pestañas: un error de validación en una pestaña oculta no se ve. Las secciones viven
  en `partials/` para compartirlas con la edición.
- **Editar:** aquí sí hay pestañas, para bloques que se tocan por separado, con la
  activa en la URL (`?tab=`). Un solo Guardar para todas; si la validación falla en una
  pestaña oculta, la pantalla salta a la pestaña del campo con error. Los datos
  sensibles van en su propia sección dentro de la pestaña que les toca, no en un aviso
  general.
- **Campos opcionales:** `<flux:label badge="Opcional">`. Lo que no lleva etiqueta se
  lee como obligatorio.
- **Tooltips** (`info-tooltip`) al lado de la etiqueta, nunca dentro: dentro, el
  clic en el icono activa el campo.
- **Interruptores y botones «añadir»** debajo de su etiqueta, en su propia línea.
- **Estados excluyentes:** un único selector, nunca dos interruptores. El formulario
  deriva los booleanos al guardar.
- **Título:** el nombre del registro se edita en el propio título y guarda al salir,
  solo ese campo — no un título de texto fijo con el nombre como campo en una pestaña.
  En el alta es un campo normal.
- **Selectores:** el desplegable de Flux (`variant="listbox"`), nunca el `<select>`
  nativo; `searchable` si es una lista de personas o puestos, `clearable` si el valor
  es opcional (en vez de una opción vacía). La fecha usa el calendario de Flux en español
  (abajo, «Selectores y fechas»).
- **Guardar y Cancelar:** barra `sticky bottom-0` a todo el ancho, con borde superior y fondo
  sólido igual al de la página (`bg-background` en las apps; `bg-zinc-50 dark:bg-zinc-900` en el
  admin de las webs), siempre visible.
- **Anchos:** listados a ancho completo, con el buscador de ancho fijo (en el móvil, a toda la fila). Fichas
  estrechas y centradas: `max-w-3xl` con pestañas, `max-w-2xl` en un formulario corto.
  La barra de Guardar/Cancelar a todo el ancho y la página con `pb-28` para que no tape
  el último campo.
- **Separadores en un formulario:** ninguno. Espacio entre secciones (`space-y-10`) y un título
  pequeño dentro de cada una. Lo que se lee y no se edita va en tarjeta (abajo, «Resumen y fichas
  de consulta»).
- **Cabecera:** `page-header` con `breadcrumbs`; las acciones secundarias, en el
  menú de tres puntos (`record-menu`).
- **Título del navegador (`<title>`):** cada pantalla pone el suyo; nunca se deja el del layout
  («Task Manager - Ruk Lab»). Es lo que se lee en la pestaña, en el historial y al buscar entre
  pestañas abiertas. Se escribe como las migas de pan al revés, de lo concreto a lo general:
  «Revisar el texto de la home / Lo que necesita de ti la IA», «Clínica Sanz / Plan del mes».
  - Una ficha (toda ruta con un registro en la URL) nombra el registro: `->title()` en
    `render()` con su nombre o título, nunca un `#[Title('Seguimiento')]` fijo, que es igual en
    todas las fichas y no distingue una pestaña de otra.
  - Un listado puede llevar `#[Title('Seguimientos')]`; si es de un proyecto, con el proyecto.
  - `tests/Feature/Routing/PageTitlesTest.php` lo vigila (cópialo de ruklab): recorre las rutas
    de Livewire y falla con una página sin título o con una ficha de título fijo.

  Visto en ruklab, 11/12/2026: la ficha de «Lo que necesita de ti la IA» salía como «Task
  Manager - Ruk Lab», y once pantallas más tenían el genérico o uno fijo.
- **Confirmaciones** con toast (`Flux::toast(text:, variant: 'success')`). Si el
  guardado redirige, el mensaje se deja en sesión (`status`) y el toast sale en
  `mount()`.
- **Avisos con acción:** `flux:callout` con `inline`, `flux:callout.heading` y
  `<x-slot:actions>`.

### Selectores y fechas

- Todo selector es el desplegable de Flux, `<flux:select variant="listbox">`; nunca el
  `<select>` nativo (un `<flux:select>` a secas lo renderiza). `searchable` si la lista es
  de personas o puestos, `clearable` si el valor es opcional, nunca una opción vacía
  del tipo «Nadie».
- La fecha usa el calendario de Flux con `locale="es-ES"`, y `clearable` si es opcional:
  ```blade
  <flux:date-picker wire:model="form.startsOn" locale="es-ES">
      <x-slot name="trigger">
          <flux:date-picker.input variant="custom" clearable />
      </x-slot>
  </flux:date-picker>
  ```
  Nunca `<flux:input type="date">` (ni `time` o `datetime-local`), ni un `flux:date-picker` sin
  `locale`: los dos siguen el idioma del navegador, y en uno en inglés salen «mm/dd/yyyy» y
  «October». Visto en gestiona-tu-restaurante, 16/11/2026.
  `tests/Unit/NativeDateFieldsTest.php` lo vigila (cópialo de app-template): falla con un campo así
  en una vista nueva, y su lista de vistas antiguas solo encoge. Al tocar una de esas vistas, pasa
  sus fechas al calendario y quítala de la lista.
- Un mes (el de unas nóminas, un cierre) se elige en un `<flux:select variant="listbox">` con los
  meses escritos en español («Octubre 2026»), no con `type="month"`: el campo nativo del mes habla el
  idioma del navegador y en uno en inglés sale «October 2026». Visto en gestiona-tu-restaurante,
  16/11/2026.

### Móvil

El admin también se usa desde el móvil.

- **El bloque del usuario (avatar, nombre y su menú con «Perfil» y «Cerrar sesión») va abajo de la
  barra lateral también en el móvil**, igual que en el escritorio. Nada de esconderlo con
  `max-lg:hidden` ni de cambiarlo por un «Salir» suelto en la cabecera: sin él, en el móvil no hay
  forma de llegar a perfil (cambiar la contraseña, conectar un asistente). La cabecera del móvil
  lleva solo la hamburguesa. Visto en gestiona-tu-restaurante, 19/11/2026, como los demás de esta sección.
- **En una fila estrecha, lo secundario baja debajo del título.** Una etiqueta (quién se encarga,
  un estado) a la derecha de un título largo lo estruja a una palabra por línea: en el móvil va
  debajo (`flex-col` y `sm:flex-row`), y en el escritorio vuelve a su sitio.
- **Una fila de listado en el móvil (una acción, un ticket, un seguimiento, un contacto…) se lee
  así, en todos los listados de gestión** (`list-row`, con `row-project` y `row-person`):
  - **El título, en dos líneas como mucho** (`line-clamp-2 break-words sm:truncate`), nunca truncado
    a una: en 390 px son unas 25 letras y «[Prueba] Responder dudas d…» no dice qué hay que hacer.
  - **Debajo, una sola línea de datos en texto, separados por «/»**: «🌐 ruklab.com / 11 dic /
    Andrea / 0/3». El proyecto con su favicon delante (`row-project`); fechas cercanas en palabras
    («Hoy», «Mañana») y las atrasadas en rojo; el estado o el tipo escritos en su color, no en una
    insignia. Lo largo se corta con «…» (`min-w-0 truncate`): la línea no se parte en dos.
  - **Solo lo que distingue una fila de otra.** Nada de una bandera de prioridad en cada fila cuando
    casi todo es «Alta»: solo sale «Urgente», escrito. Quien mira no sale (en su lista se repetiría en
    cada fila); sale el nombre de otra persona o «Sin asignar» (`row-person`).
  - **Lo que en el escritorio es una columna baja a esa línea**; nunca se esconde con
    `hidden sm:block`, que deja al móvil sin el dato.
  - **Iconos a la izquierda (el estado, la casilla) y los tres puntos arriba a la derecha**, fuera de
    la línea de datos, que queda alineada con el título. Una insignia de ancho variable a la izquierda
    (un tipo, un verbo) pasa en el móvil a ser la primera palabra de la línea de datos, o los títulos no
    quedan alineados.
  - En el escritorio, la fila de siempre: una línea, título truncado y los datos en columnas.
  - **Una tabla de registros (`flux:table`) lo hace sola con `resources/css/phone-rows.css`**, importado en
    `app.css`: por debajo de 640 px, la tabla cuyo nombre enlaza a su ficha (un `record-link`, que lleva
    `data-record-link`, o un enlace en la primera celda) pasa a filas con el nombre en dos líneas y las demás
    columnas debajo, separadas por «/». Las tablas de cifras no tienen ese enlace y siguen como tabla; a una
    que deba seguir siéndolo se le pone `data-phone-rows="off"`. El fichero es el mismo en todos los
    proyectos: si cambia, se copia a todos.

  Visto en ruklab, 08/12/2026: en las listas de acciones, tickets y seguimientos solo se leían tres
  palabras del título, el proyecto y el estado no salían en el móvil, y la línea de datos era una
  hilera de iconos (favicon, bandera, avatar) que no se entendía.
- **La cabecera de la pantalla: título arriba y botones debajo** cuando no caben a su lado
  (`page-header` lo hace solo, con `flex-wrap` y el título con `min-w-48 flex-1`); una cabecera de
  listado escrita a mano lleva `flex flex-wrap justify-between gap-4`. Un menú de tres puntos solo cabe y se queda a
  la derecha. Al lado, los botones tapaban el título («O… Insertar en tu web») y salían de la pantalla.
- **El buscador ocupa la fila en el móvil** (`w-full sm:w-72` en `search-input`); con su ancho
  fijo se cortaba el texto («Buscar p»).
- **Un solo margen lateral en el móvil.** `flux:main` ya pone el suyo; la raíz de cada pantalla
  lleva `lg:p-8`, no `p-8`, o en el móvil se suman y quedan 56 px a cada lado. Con barra fija de
  Guardar: `pb-28 lg:p-8 lg:pb-28`. La barra `sticky`, que sangra hasta el borde, lleva
  `-mx-6 px-6 lg:-mx-8 lg:px-8`: con `-mx-8` a secas sobresale 8 px y la página entera se desplaza
  de lado. Visto en cierzo-formacion, 19/11/2026: 73 pantallas con el margen doble.
- **Las pestañas segmentadas (`flux:tabs variant="segmented"`) se deslizan dentro de su caja:**
  `class="max-w-full overflow-x-auto [scrollbar-width:none]"`. Sin eso, las vistas de un listado o
  las pestañas de una ficha no caben en 390 px y empujan la página entera de lado. Dentro de un
  `<fieldset>`, este lleva `min-w-0`: por defecto no encoge por debajo de su contenido. Visto en
  cierzo-formacion, 19/11/2026.
- **`tests/Unit/MobileLayoutTest.php` lo vigila** (en las webs, `AdminMobileLayoutTest.php`; cópialo
  de app-template o de cierzo-formacion): falla con un `p-8` o un `-mx-8` en una vista de gestión, o
  con unas pestañas segmentadas sin `overflow-x-auto`.
- **Se revisa a 390 px de ancho**, con cada rol, no solo con el escritorio. Orca no cambia el ancho
  de la ventana (`viewport --width` y `set device` devuelven éxito y la página sigue a ancho de
  escritorio): se abre una página de la app o del admin, se cambia su `body` por un `<iframe>` de 390 px con la
  pantalla a revisar (mismo origen, así lleva la sesión) y se compara `scrollWidth` con
  `clientWidth` dentro del iframe. Si el primero es mayor, la página se desplaza de lado: busca el
  elemento cuyo borde derecho pasa del ancho y que no está dentro de una caja con scroll propio.

=== .ai/testing rules ===

# Testing

## Folder Structure
Pattern: `tests/Feature/{ClassType}/{Module}/` (type first, then module — Users, Billing, etc.)
- `tests/Feature/Commands/App/`, `tests/Feature/Jobs/Billing/`, etc.
- `tests/Feature/Models/`, `tests/Feature/Policies/` → shared, not by module

## Required Syntax
Use Pest with `describe()` + `it()`. NEVER use `test()`.

```php
describe('ClassName', function () {
    describe('method_name', function () {
        it('should do something', function () { });
    });
});
```

## Execution
- The suite runs on MySQL, from `.env.testing` (see `.ai/guidelines/database.md`).
  `php artisan test` runs all of it in well under a minute — the old "never run
  the full suite, it runs out of memory" rule was an artefact of SQLite
  `:memory:` and no longer applies.
- While working, still run the narrowest thing that proves the change:
  `php artisan test --compact tests/Feature/ExampleTest.php` or `--filter=testName`.
  Run the whole suite before calling a task done.

## Rules
- One test file per class; add `describe()` blocks to existing files
- Search before creating: `find tests -name "*Name*Test.php"`
- Flux UI modals/toasts: test state changes, not visual behavior
- First `describe()` = class name, nested `describe()` = method name
- Find the row under test by a value only it has (DNI, email, id), never by a name:
  Faker repeats first names, so a test that picks "the row named Marta" among 30 random
  students fails once in a while.
- NEVER put `it()` directly under the class-level `describe()`

## Test Maintenance
When modifying logic:
1. Search for existing tests covering the modified functionality
2. Update existing tests to reflect new behavior
3. Create new tests if none exist
4. Run related tests after changes

## Browser Tests (Pest 4)
- Location: `tests/Browser/`
- Use for JavaScript/Alpine functionality requiring real browser interaction
- Use `@data-test` selectors: `->click('@resolve-feedback')` (maps to `data-test="resolve-feedback"`)

## Database Errors During Tests
- If you see "database is being recreated", "table not found", "database locked" or similar: **tests are likely running in another terminal**
- Wait for the other process to finish before running your tests
- Check for other running test processes before assuming a real DB problem

## Livewire Form Tests
- When creating a Form class (`app/Livewire/Forms/`), MUST create its test
- Host component in `tests/Support/Livewire/{FormName}TestComponent.php`
- Test file in `tests/Feature/Forms/{Module}/{FormName}Test.php`
- Test: initialization, validation (`rules()` or `#[Validate]`), save methods, `updated()` hook

=== .ai/guias-comunes rules ===

# Guías comunes

- Las guías de `.ai/guidelines/` que aparecen en `.ai/guidelines/.sync` vienen del repositorio
  de guías (`~/proyectos/guias`, `soyCristianRico/guias`). Ahí está la versión buena: aquí hay
  una copia.
- El resto de ficheros de `.ai/guidelines/` (los que no están en `.sync`, como
  `styling-proyecto.md`) son propios de este proyecto y se editan aquí con normalidad.
- Si Claude no programa como queremos y la corrección vale para todos los proyectos, corrige la
  guía común aquí mismo y, al terminar, súbela y repártela:
  1. `~/proyectos/guias/sync-guias.sh traer <este-proyecto> <guia.md>`
  2. Commit y push en `~/proyectos/guias`.
  3. `~/proyectos/guias/sync-guias.sh aplicar` (copia a todos, regenera cada CLAUDE.md y hace
     commit en cada proyecto). Nunca push de todos a la vez: cada proyecto se sube cuando toque.
- Si la corrección solo vale para este proyecto, no toques la guía común: escríbela en una guía
  propia (`<tema>-proyecto.md`).
- Nunca edites el CLAUDE.md a mano: se genera con `php artisan boost:update` a partir de
  `.ai/guidelines/`.

=== .ai/clean-code rules ===

# Clean code

- Names carry the intent: a reader should not need a comment to know what a class,
  method or variable is for. English names for everything in code, even when the UI
  text is Spanish (see formatting).
- One responsibility per class and per method. If a method needs "and" to describe
  it, split it. Keep methods short and at one level of abstraction.
- Comments explain *why*, never *what*. Delete commented-out code and dead code.
- No magic values: repeated or meaningful literals become an enum, a constant or config.
- Early returns over nested conditionals. Avoid boolean flag parameters.
- Do not repeat yourself, but do not abstract before the second real use.
- Do not add what nobody asked for (fields, options, layers).

=== .ai/javascript rules ===

# JavaScript & Alpine

## Alpine Component Structure

```javascript
Alpine.data('componentName', (serverData) => ({
    // Data (from server)
    items: serverData || [],

    // State (client-side)
    chart: null,
    isOpen: false,
    filter: Alpine.$persist('all').as('component-filter'),

    // Getters
    get filteredItems() { ... },

    // Lifecycle
    init() { ... },
    destroy() { ... },

    // Public: Actions
    toggle(id) { ... },

    // Public: Formatters
    formatNumber(val) { ... },

    // Private
    _initChart() { ... },
    _bindEvents() { ... },
}));
```

Section order: Data → State → Getters → Lifecycle → Public Actions → Public Formatters → Private (`_` prefix).

## Non-Reactive Data

Store library instances outside Alpine's reactive data to avoid proxy issues:

```javascript
Alpine.data('component', () => {
    let editorInstance = null;
    return {
        init() { editorInstance = this.$refs.editor.getEditor(); },
    };
});
```

## Flux Editor Auto-Save Pattern

Use Alpine with `$wire` instead of `wire:model` for `flux:editor` with debounced saving. Use `:value="$form->body"` on the component. Listen to `flux:editor:ready`, store the editor instance outside reactive data, and debounce `$wire.saveBody(html)` on editor `update` events.

## Optimistic UI Pattern

Update UI immediately, rollback on failure:

```javascript
async saveItem() {
    const original = this.item.text;
    this.item.text = newText;
    const success = await $wire.save(newText);
    if (!success) {
        this.item.text = original;
        Flux.toast({ text: 'Error message', variant: 'warning' });
    }
}
```

## Instant UI Feedback

A click that only shows, hides or counts something on screen must not wait for the
server: on a slow connection a `wire:model.live` round trip makes the screen feel
broken. Reach for this whenever the answer is already in the browser.

- Keep the input deferred (`wire:model`, no `.live`) when the server does not need the
  value until an action runs; the value travels with that action.
- Show and hide in the browser: Alpine state (`x-show`, `x-text`) for state Alpine owns,
  or a CSS `:has()` rule on the state Flux already puts in the DOM (`data-checked`,
  `aria-expanded`...).
- Use `.live` only when the server has to answer each change: a filter that reloads the
  list, a select that depends on another, a count that comes from the database.
- When the change is a write, save in the background with the optimistic pattern above.

**`$wire.<array>` filled by `wire:model` on a checkbox group does not wake Alpine
effects**: `x-show="$wire.selected.length > 0"` never updates (Livewire 4.3, seen in the
fees list of cierzo-formacion). Show the bulk actions with CSS instead:

```blade
<div class="group/list space-y-6">
    <div class="hidden group-has-[[data-flux-checkbox][data-checked]]/list:flex">
        <flux:button wire:click="markSelectedPaid">Marcar como pagadas</flux:button>
    </div>

    <flux:checkbox wire:model="selected" value="{{ $row->id }}" />
</div>
```

## Component Communication
- Dispatch: `window.dispatchEvent(new CustomEvent('event-name', { detail: { data } }))`
- Listen: `window.addEventListener('event-name', (e) => { ... })`
- Use `$watch()` to react to state changes

## External JS Modules
- Place in `resources/js/`, import in `app.js`
- Use `_method()` for protected methods (not `#method` - causes context issues)
- Export public API via `window` for Alpine access

## Selectors
- Use `data-` attributes for JS hooks, not classes
- Extract repeated selectors to constants

=== .ai/permissions rules ===

# Permissions

## NEVER without explicit user permission
- `migrate:fresh`, `migrate:rollback`, `db:wipe`
- Delete files
- `composer update/require`, `npm update/install`

=== .ai/coderabbit rules ===

# CodeRabbit

## When to run
Only when user explicitly requests ("run coderabbit", "analyze with coderabbit")

## Command
`coderabbit --prompt-only --type uncommitted`

## Implement
Security vulnerabilities, race conditions, memory leaks, significant logic errors

## Ignore
Style issues (Pint handles it), pedantic suggestions, excessive validations

=== .ai/textos rules ===

# Textos de la interfaz

Vale para todo lo que lee una persona en pantalla o en un correo: ayudas, avisos, errores,
confirmaciones y resúmenes, tanto en la parte pública como en la de gestión.

- **Se escriben como se lo dirías a esa persona en voz alta**, con frases completas y unidas entre sí.
  Nada de encadenar frases de tres palabras.
  - Mal: «Al pulsar el botón pasas a la página de pago, con tarjeta. El pedido se hace cuando el pago entra.»
  - Bien: «Al pulsar el botón irás a la página de pago, donde podrás pagar con tarjeta.»
- **Un dato que lee el alumno o el cliente va en una frase**, no como etiqueta y valor.
  - Mal: «Pago: 8,00 € pagados». Bien: «Has pagado 8 €».
- **Un error dice qué ha pasado y qué puede hacer la persona.**
- **Las etiquetas de los campos, los botones y las columnas de una tabla siguen siendo cortos.**
- **Antes de enseñar una pantalla se leen seguidos todos sus textos**, también los avisos, los errores y
  los correos.

Caso: los pedidos de material de cierzo-formacion, 24/12/2026. Cristian: «frase corta, coma, frase corta…
va todo a trompicones».

=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to enhance the user's satisfaction building Laravel applications.

## Foundational Context
This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.3.21
- laravel/fortify (FORTIFY) - v1
- laravel/framework (LARAVEL) - v12
- laravel/mcp (MCP) - v0
- laravel/prompts (PROMPTS) - v0
- laravel/sanctum (SANCTUM) - v4
- livewire/flux (FLUXUI_FREE) - v2
- livewire/flux-pro (FLUXUI_PRO) - v2
- livewire/livewire (LIVEWIRE) - v4
- laravel/pint (PINT) - v1
- laravel/sail (SAIL) - v1
- pestphp/pest (PEST) - v4
- phpunit/phpunit (PHPUNIT) - v12
- rector/rector (RECTOR) - v2
- tailwindcss (TAILWINDCSS) - v4

## Conventions
- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts
- Do not create verification scripts or tinker when tests cover that functionality and prove it works. Unit and feature tests are more important.

## Application Structure & Architecture
- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling
- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Replies
- Be concise in your explanations - focus on what's important rather than explaining obvious details.

## Documentation Files
- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

## Laravel Boost
- Laravel Boost is an MCP server that comes with powerful tools designed specifically for this application. Use them.

## Artisan
- Use the `list-artisan-commands` tool when you need to call an Artisan command to double-check the available parameters.

## URLs
- Whenever you share a project URL with the user, you should use the `get-absolute-url` tool to ensure you're using the correct scheme, domain/IP, and port.

## Tinker / Debugging
- You should use the `tinker` tool when you need to execute PHP to debug code or query Eloquent models directly.
- Use the `database-query` tool when you only need to read from the database.

## Reading Browser Logs With the `browser-logs` Tool
- You can read browser logs, errors, and exceptions using the `browser-logs` tool from Boost.
- Only recent browser logs will be useful - ignore old logs.

## Searching Documentation (Critically Important)
- Boost comes with a powerful `search-docs` tool you should use before any other approaches when dealing with Laravel or Laravel ecosystem packages. This tool automatically passes a list of installed packages and their versions to the remote Boost API, so it returns only version-specific documentation for the user's circumstance. You should pass an array of packages to filter on if you know you need docs for particular packages.
- The `search-docs` tool is perfect for all Laravel-related packages, including Laravel, Inertia, Livewire, Filament, Tailwind, Pest, Nova, Nightwatch, etc.
- You must use this tool to search for Laravel ecosystem documentation before falling back to other approaches.
- Search the documentation before making code changes to ensure we are taking the correct approach.
- Use multiple, broad, simple, topic-based queries to start. For example: `['rate limiting', 'routing rate limiting', 'routing']`.
- Do not add package names to queries; package information is already shared. For example, use `test resource table`, not `filament 4 test resource table`.

### Available Search Syntax
- You can and should pass multiple queries at once. The most relevant results will be returned first.

1. Simple Word Searches with auto-stemming - query=authentication - finds 'authenticate' and 'auth'.
2. Multiple Words (AND Logic) - query=rate limit - finds knowledge containing both "rate" AND "limit".
3. Quoted Phrases (Exact Position) - query="infinite scroll" - words must be adjacent and in that order.
4. Mixed Queries - query=middleware "rate limit" - "middleware" AND exact phrase "rate limit".
5. Multiple Queries - queries=["authentication", "middleware"] - ANY of these terms.

=== php rules ===

## PHP

- Always use strict typing at the head of a `.php` file: `declare(strict_types=1);`.
- Always use curly braces for control structures, even if it has one line.

### Constructors
- Use PHP 8 constructor property promotion in `__construct()`.
    - <code-snippet>public function __construct(public GitHub $github) { }</code-snippet>
- Do not allow empty `__construct()` methods with zero parameters unless the constructor is private.

### Type Declarations
- Always use explicit return type declarations for methods and functions.
- Use appropriate PHP type hints for method parameters.

<code-snippet name="Explicit Return Types and Method Params" lang="php">
protected function isAccessible(User $user, ?string $path = null): bool
{
    ...
}
</code-snippet>

## Comments
- Prefer PHPDoc blocks over inline comments. Never use comments within the code itself unless there is something very complex going on.

## PHPDoc Blocks
- Add useful array shape type definitions for arrays when appropriate.

## Enums
- Typically, keys in an Enum should be TitleCase. For example: `FavoritePerson`, `BestLake`, `Monthly`.

=== tests rules ===

## Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test --compact` with a specific filename or filter.

=== laravel/core rules ===

## Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using the `list-artisan-commands` tool.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Database
- Always use proper Eloquent relationship methods with return type hints. Prefer relationship methods over raw queries or manual joins.
- Use Eloquent models and relationships before suggesting raw database queries.
- Avoid `DB::`; prefer `Model::query()`. Generate code that leverages Laravel's ORM capabilities rather than bypassing them.
- Generate code that prevents N+1 query problems by using eager loading.
- Use Laravel's query builder for very complex database operations.

### Model Creation
- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `list-artisan-commands` to check the available options to `php artisan make:model`.

### APIs & Eloquent Resources
- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

### Controllers & Validation
- Always create Form Request classes for validation rather than inline validation in controllers. Include both validation rules and custom error messages.
- Check sibling Form Requests to see if the application uses array or string based validation rules.

### Queues
- Use queued jobs for time-consuming operations with the `ShouldQueue` interface.

### Authentication & Authorization
- Use Laravel's built-in authentication and authorization features (gates, policies, Sanctum, etc.).

### URL Generation
- When generating links to other pages, prefer named routes and the `route()` function.

### Configuration
- Use environment variables only in configuration files - never use the `env()` function directly outside of config files. Always use `config('app.name')`, not `env('APP_NAME')`.

### Testing
- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

### Vite Error
- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== laravel/v12 rules ===

## Laravel 12

- Use the `search-docs` tool to get version-specific documentation.
- Since Laravel 11, Laravel has a new streamlined file structure which this project uses.

### Laravel 12 Structure
- In Laravel 12, middleware are no longer registered in `app/Http/Kernel.php`.
- Middleware are configured declaratively in `bootstrap/app.php` using `Application::configure()->withMiddleware()`.
- `bootstrap/app.php` is the file to register middleware, exceptions, and routing files.
- `bootstrap/providers.php` contains application specific service providers.
- The `app\Console\Kernel.php` file no longer exists; use `bootstrap/app.php` or `routes/console.php` for console configuration.
- Console commands in `app/Console/Commands/` are automatically available and do not require manual registration.

### Database
- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.
- Laravel 12 allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models
- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== mcp/core rules ===

## Laravel MCP

- MCP (Model Context Protocol) is very new. You must use the `search-docs` tool to get documentation for how to write and test Laravel MCP servers, tools, resources, and prompts effectively.
- MCP servers need to be registered with a route or handle in `routes/ai.php`. Typically, they will be registered using `Mcp::web()` to register an HTTP streaming MCP server.
- Servers are very testable; use the `search-docs` tool to find testing instructions.
- Do not run `mcp:start`. This command hangs waiting for JSON-RPC MCP requests.
- Some MCP clients use Node, which has its own certificate store. If a user tries to connect to their web MCP server locally using HTTPS, it could fail due to this reason. They will need to switch to HTTP during local development.

=== fluxui-pro/core rules ===

## Flux UI Pro

- This project is using the Pro version of Flux UI. It has full access to the free components and variants, as well as full access to the Pro components and variants.
- Flux UI is a component library for Livewire. Flux is a robust, hand-crafted UI component library for your Livewire applications. It's built using Tailwind CSS and provides a set of components that are easy to use and customize.
- You should use Flux UI components when available.
- Fallback to standard Blade components if Flux is unavailable.
- If available, use the `search-docs` tool to get the exact documentation and code snippets available for this project.
- Flux UI components look like this:

<code-snippet name="Flux UI Component Example" lang="blade">
    <flux:button variant="primary"/>
</code-snippet>

### Available Components
This is correct as of Boost installation, but there may be additional components within the codebase.

<available-flux-components>
accordion, autocomplete, avatar, badge, brand, breadcrumbs, button, calendar, callout, card, chart, checkbox, command, composer, context, date-picker, dropdown, editor, field, file-upload, heading, icon, input, kanban, modal, navbar, otp-input, pagination, pillbox, popover, profile, radio, select, separator, skeleton, slider, switch, table, tabs, text, textarea, time-picker, toast, tooltip
</available-flux-components>

=== livewire/core rules ===

## Livewire

- Use the `search-docs` tool to find exact version-specific documentation for how to write Livewire and Livewire tests.
- Use the `php artisan make:livewire [Posts\CreatePost]` Artisan command to create new components.
- State should live on the server, with the UI reflecting it.
- All Livewire requests hit the Laravel backend; they're like regular HTTP requests. Always validate form data and run authorization checks in Livewire actions.

## Livewire Best Practices
- Livewire components require a single root element.
- Use `wire:loading` and `wire:dirty` for delightful loading states.
- Add `wire:key` in loops:

    ```blade
    @foreach ($items as $item)
        <div wire:key="item-{{ $item->id }}">
            {{ $item->name }}
        </div>
    @endforeach
    ```

- Prefer lifecycle hooks like `mount()`, `updatedFoo()` for initialization and reactive side effects:

<code-snippet name="Lifecycle Hook Examples" lang="php">
    public function mount(User $user) { $this->user = $user; }
    public function updatedSearch() { $this->resetPage(); }
</code-snippet>

## Testing Livewire

<code-snippet name="Example Livewire Component Test" lang="php">
    Livewire::test(Counter::class)
        ->assertSet('count', 0)
        ->call('increment')
        ->assertSet('count', 1)
        ->assertSee(1)
        ->assertStatus(200);
</code-snippet>

<code-snippet name="Testing Livewire Component Exists on Page" lang="php">
    $this->get('/posts/create')
    ->assertSeeLivewire(CreatePost::class);
</code-snippet>

=== pint/core rules ===

## Laravel Pint Code Formatter

- You must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

## Pest
### Testing
- If you need to verify a feature is working, write or update a Unit / Feature test.

### Pest Tests
- All tests must be written using Pest. Use `php artisan make:test --pest {name}`.
- You must not remove any tests or test files from the tests directory without approval. These are not temporary or helper files - these are core to the application.
- Tests should test all of the happy paths, failure paths, and weird paths.
- Tests live in the `tests/Feature` and `tests/Unit` directories.
- Pest tests look and behave like this:
<code-snippet name="Basic Pest Test Example" lang="php">
it('is true', function () {
    expect(true)->toBeTrue();
});
</code-snippet>

### Running Tests
- Run the minimal number of tests using an appropriate filter before finalizing code edits.
- To run all tests: `php artisan test --compact`.
- To run all tests in a file: `php artisan test --compact tests/Feature/ExampleTest.php`.
- To filter on a particular test name: `php artisan test --compact --filter=testName` (recommended after making a change to a related file).
- When the tests relating to your changes are passing, ask the user if they would like to run the entire test suite to ensure everything is still passing.

### Pest Assertions
- When asserting status codes on a response, use the specific method like `assertForbidden` and `assertNotFound` instead of using `assertStatus(403)` or similar, e.g.:
<code-snippet name="Pest Example Asserting postJson Response" lang="php">
it('returns all', function () {
    $response = $this->postJson('/api/docs', []);

    $response->assertSuccessful();
});
</code-snippet>

### Mocking
- Mocking can be very helpful when appropriate.
- When mocking, you can use the `Pest\Laravel\mock` Pest function, but always import it via `use function Pest\Laravel\mock;` before using it. Alternatively, you can use `$this->mock()` if existing tests do.
- You can also create partial mocks using the same import or self method.

### Datasets
- Use datasets in Pest to simplify tests that have a lot of duplicated data. This is often the case when testing validation rules, so consider this solution when writing tests for validation rules.

<code-snippet name="Pest Dataset Example" lang="php">
it('has emails', function (string $email) {
    expect($email)->not->toBeEmpty();
})->with([
    'james' => 'james@laravel.com',
    'taylor' => 'taylor@laravel.com',
]);
</code-snippet>

=== pest/v4 rules ===

## Pest 4

- Pest 4 is a huge upgrade to Pest and offers: browser testing, smoke testing, visual regression testing, test sharding, and faster type coverage.
- Browser testing is incredibly powerful and useful for this project.
- Browser tests should live in `tests/Browser/`.
- Use the `search-docs` tool for detailed guidance on utilizing these features.

### Browser Testing
- You can use Laravel features like `Event::fake()`, `assertAuthenticated()`, and model factories within Pest 4 browser tests, as well as `RefreshDatabase` (when needed) to ensure a clean state for each test.
- Interact with the page (click, type, scroll, select, submit, drag-and-drop, touch gestures, etc.) when appropriate to complete the test.
- If requested, test on multiple browsers (Chrome, Firefox, Safari).
- If requested, test on different devices and viewports (like iPhone 14 Pro, tablets, or custom breakpoints).
- Switch color schemes (light/dark mode) when appropriate.
- Take screenshots or pause tests for debugging when appropriate.

### Example Tests

<code-snippet name="Pest Browser Test Example" lang="php">
it('may reset the password', function () {
    Notification::fake();

    $this->actingAs(User::factory()->create());

    $page = visit('/sign-in'); // Visit on a real browser...

    $page->assertSee('Sign In')
        ->assertNoJavascriptErrors() // or ->assertNoConsoleLogs()
        ->click('Forgot Password?')
        ->fill('email', 'nuno@laravel.com')
        ->click('Send Reset Link')
        ->assertSee('We have emailed your password reset link!')

    Notification::assertSent(ResetPassword::class);
});
</code-snippet>

<code-snippet name="Pest Smoke Testing Example" lang="php">
$pages = visit(['/', '/about', '/contact']);

$pages->assertNoJavascriptErrors()->assertNoConsoleLogs();
</code-snippet>

=== tailwindcss/core rules ===

## Tailwind CSS

- Use Tailwind CSS classes to style HTML; check and use existing Tailwind conventions within the project before writing your own.
- Offer to extract repeated patterns into components that match the project's conventions (i.e. Blade, JSX, Vue, etc.).
- Think through class placement, order, priority, and defaults. Remove redundant classes, add classes to parent or child carefully to limit repetition, and group elements logically.
- You can use the `search-docs` tool to get exact examples from the official documentation when needed.

### Spacing
- When listing items, use gap utilities for spacing; don't use margins.

<code-snippet name="Valid Flex Gap Spacing Example" lang="html">
    <div class="flex gap-8">
        <div>Superior</div>
        <div>Michigan</div>
        <div>Erie</div>
    </div>
</code-snippet>

### Dark Mode
- If existing pages and components support dark mode, new pages and components must support dark mode in a similar way, typically using `dark:`.

=== tailwindcss/v4 rules ===

## Tailwind CSS 4

- Always use Tailwind CSS v4; do not use the deprecated utilities.
- `corePlugins` is not supported in Tailwind v4.
- In Tailwind v4, configuration is CSS-first using the `@theme` directive — no separate `tailwind.config.js` file is needed.

<code-snippet name="Extending Theme in CSS" lang="css">
@theme {
  --color-brand: oklch(0.72 0.11 178);
}
</code-snippet>

- In Tailwind v4, you import Tailwind using a regular CSS `@import` statement, not using the `@tailwind` directives used in v3:

<code-snippet name="Tailwind v4 Import Tailwind Diff" lang="diff">
   - @tailwind base;
   - @tailwind components;
   - @tailwind utilities;
   + @import "tailwindcss";
</code-snippet>

### Replaced Utilities
- Tailwind v4 removed deprecated utilities. Do not use the deprecated option; use the replacement.
- Opacity values are still numeric.

| Deprecated |	Replacement |
|------------+--------------|
| bg-opacity-* | bg-black/* |
| text-opacity-* | text-black/* |
| border-opacity-* | border-black/* |
| divide-opacity-* | divide-black/* |
| ring-opacity-* | ring-black/* |
| placeholder-opacity-* | placeholder-black/* |
| flex-shrink-* | shrink-* |
| flex-grow-* | grow-* |
| overflow-ellipsis | text-ellipsis |
| decoration-slice | box-decoration-slice |
| decoration-clone | box-decoration-clone |
</laravel-boost-guidelines>
