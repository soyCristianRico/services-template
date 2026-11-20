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
