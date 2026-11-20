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
