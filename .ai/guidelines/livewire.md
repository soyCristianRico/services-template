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
