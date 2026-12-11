# rustybar Design System

The rustybar dashboard is a tool for developers who read errors under pressure. It must show the facts of an error fast: what failed, where, how often, and since when. It uses the neutral shadcn-vue theme of the Laravel starter kit, with rules for an error tracker on top.

The tokens are in `resources/css/app.css`. If this file and `app.css` disagree on a value, `app.css` is correct.

## Voice

Short, exact and technical. A label names the thing or the action: "Copy the DSN", "Resolve", "Send a test event". A description gives the fact and the next step.

- Show numbers, times and states. Do not hide them behind adjectives.
- An error message says what happened, then what to do.
- No mascots, no jokes, no celebration text. "First event received" is enough.
- Do not add an "AI" label unless the feature uses AI.

## Color

The tokens are CSS variables on `:root` (light) and `.dark` (dark) in `resources/css/app.css`, in OKLCH. Tailwind reads them through `@theme inline`, so use the Tailwind names: `bg-background`, `text-muted-foreground`, `border-border`.

| Token | Light | Dark | Role |
|-------|-------|------|------|
| `--background` | `oklch(1 0 0)`, white | `oklch(0.145 0 0)`, about `#0a0a0a` | Page background |
| `--foreground` | `oklch(0.145 0 0)` | `oklch(0.985 0 0)` | Headings, values, body text |
| `--card` | `oklch(1 0 0)` | `oklch(0.145 0 0)` | Cards and panels |
| `--muted` | `oklch(0.97 0 0)` | `oklch(0.269 0 0)` | Code backgrounds, nested surfaces |
| `--muted-foreground` | `oklch(0.556 0 0)` | `oklch(0.708 0 0)` | Descriptions, labels, hints |
| `--primary` | `oklch(0.205 0 0)` | `oklch(0.985 0 0)` | Primary buttons |
| `--accent` | `oklch(0.97 0 0)` | `oklch(0.269 0 0)` | Hover state of ghost buttons |
| `--border`, `--input` | `oklch(0.922 0 0)` | `oklch(0.269 0 0)` | Borders and inputs |
| `--ring` | `oklch(0.87 0 0)` | `oklch(0.439 0 0)` | Focus ring |
| `--destructive` | `oklch(0.577 0.245 27.325)` | `oklch(0.396 0.141 25.723)` | Destructive actions |
| `--sidebar-*` | Light gray | Dark gray | The sidebar |
| `--chart-1` to `--chart-5` | | | Charts |

**Rules**

- Use the tokens. Do not write a gray as a hex value in a component.
- Each color must work in the light and the dark theme. Test a page in both.
- A state color (green, amber, red) is a Tailwind palette color with a 10 percent background and a 30 percent border, for example `bg-emerald-500/10 border-emerald-600/30`.
- Color is never the only signal. A badge also has a word.

### Issue levels (Proposal)

This is a proposal for the M1 app stream. The issue list and the issue page use it.

| Level | Color | Note |
|-------|-------|------|
| `fatal` | `red-700` | Also the Rollbar level `critical` |
| `error` | `red-600` | |
| `warning` | `amber-600` | |
| `info` | `blue-600` | |
| `debug` | `neutral-500` | |

### Issue states (Proposal)

| State | Badge |
|-------|-------|
| Unresolved | Outline badge, `text-foreground` |
| Resolved | `emerald-600` text on `emerald-500/10` |
| Muted | `text-muted-foreground` on `bg-muted` |
| Regression | `red-600` text on `red-500/10`, with the word "Regression" |

## Typography

| Family | Source | Use |
|--------|--------|-----|
| Instrument Sans 400, 500, 600 | `bunny()` in `vite.config.ts`, added by `@fonts` in `resources/views/app.blade.php` | Headings, body text, labels, buttons |
| The system monospace font | Tailwind `font-mono` | Everything a person copies or compares |

**Rules**

- Use `font-mono` for ids, event ids, fingerprints, DSNs, tokens, URLs, counts, times, releases, file paths and stack frames.
- Headings use weight 600. Body text uses weight 400 or 500.
- Code text is 13px (`text-[13px]`). Body text is 14px (`text-sm`).
- A small label above a field group is uppercase, `text-xs`, weight 500, `tracking-wide`, `text-muted-foreground`.

## Shape & Depth

- **Radius:** `--radius` is `0.625rem` (10px). `rounded-lg` is 10px, `rounded-md` is 8px and `rounded-sm` is 6px. Cards and sections use `rounded-xl`.
- **Borders:** 1px `border-border`. An empty state or a "waiting" state uses a dashed border.
- **Shadows:** `shadow-sm` on cards only. No large shadows.

## Icons

Use Lucide icons from `@lucide/vue`, for example `Copy`, `Check` and `CircleCheck`. The default size is `size-4`. Do not add a second icon library.

## Dark mode

`useAppearance` (`resources/js/composables/useAppearance.ts`) sets `light`, `dark` or `system`. It toggles the `dark` class on `<html>`. The `appearance` cookie lets the server render the correct theme. The settings page `settings/Appearance` changes it.

## Components

The base components are shadcn-vue components in `resources/js/components/ui`: alert, avatar, badge, breadcrumb, button, card, checkbox, collapsible, dialog, dropdown-menu, input, input-otp, label, navigation-menu, select, separator, sheet, sidebar, skeleton, sonner, spinner and tooltip. For tabs, use the `Tabs*` parts of `reka-ui`.

The setup components are in `resources/js/components/setup`:

| Component | Key rules |
|-----------|-----------|
| `CopyButton` | A ghost icon button with `Copy`. After a copy, it shows `Check` in `emerald-600` for 1.5 seconds. On plain HTTP, it copies with a temporary text field. |
| `CodeBlock` | A `font-mono` block on `bg-muted/50` with a header row: the language and a `CopyButton`. Long lines scroll. |
| `SecretField` | A label and one `font-mono` value on one line with a `CopyButton`. A missing value shows a dashed box with the reason. |
| `SdkSnippetTabs` | A segmented control for the SDK family, and underline tabs for each platform. Each step has a number, a title and a `CodeBlock`. |

**Rules**

- Each DSN, token, key, command and snippet has a copy button.
- An empty state has a dashed border, one short sentence and a command or a snippet that fills it. No illustrations.
- A live state (waiting for an event) has a small dot with `animate-ping` and `motion-reduce:animate-none`, plus `role="status"`.
- A deferred Inertia prop shows a skeleton while it loads.

## Error pages

The HTTP error pages (`resources/views/errors/`) load no build assets and no outside fonts. `errors/layout.blade.php` copies the token values that it needs into an inline `<style>`, with a `prefers-color-scheme: dark` block. If you change a token in `app.css`, change it in the layout too.

## Spacing & Layout

- A page has `px-4 py-8` and a maximum width (`max-w-4xl` for a form or a guide).
- Sections on a page have a 32px gap (`gap-8`). Fields in a section have a 16px gap (`gap-4`).
- Transitions are 150 to 200 ms.

## Banned

- Illustrations, mascots or cartoons in empty states.
- Confetti, bounce or spring animations.
- Gradient fills on a button, a card or text.
- A second icon library.
- A token, an id, a DSN or a count in a proportional font.
- Color as the only signal of a level or a state.
- Real names, real email addresses or real tokens in screenshots. Use `example.com`.
