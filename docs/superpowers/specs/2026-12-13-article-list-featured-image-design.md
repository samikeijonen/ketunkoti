# Article list: featured image on the right

Date: 2026-12-13
Status: approved (small change)

## Intent

The article lists are text-only rows (date, title, arrow). Sami wants the featured image in them, keeping the `latest-posts` row design, with the image at the right end of each row. Reference: an editorial list where each row has text on the left and a landscape photo on the right, rows separated by thin rules.

## Goals

- Each article row shows its featured image on the right.
- The row otherwise keeps the current look: date column, large Cormorant title, top/bottom rules, whole row clickable, hover and focus states.

## Non-goals

- No excerpt (decided: leave it out).
- No category eyebrow above the title; the date stays in its own column.
- No grid/card layout.

## Anti-goals

- Custom classes or custom blocks where a core block setting does the job.
- A broken-looking row when an article has no featured image.

## Approaches considered

1. **Thumbnail in the existing row (chosen):** add a core Featured Image block as the last flex item of `.latest-posts__row`. Smallest change, keeps the editorial list look.
2. Card grid like `homes-grid`: rejected, makes articles look like home listings and was not what Sami asked for.
3. Large lead article plus list: rejected, Sami wants the same row for every article.

## Design

- **Block:** `core/post-featured-image` replaces the arrow icon at the end of each row. Settings: `aspectRatio: 16/9` (article images are generated at 1920×1080; 3:2 clipped their corner elements), `sizeSlug: medium_large`, fixed flex width `20rem`, small border radius matching the home cards, `isLink: false` (the title link's stretched `::after` already makes the whole row clickable).
- **Arrow:** removed; the image closes the row.
- **No featured image:** the block renders nothing, the title fills the row. No fallback.
- **Mobile (≤600px):** image full width, shown above the date and title. Added to the existing `latest-posts__row` media query in `style.css` (and the built `style.min.css`).
- **Hover:** existing title colour change stays; icon transform rules are removed with the icon.

## Scope

- Patterns: `latest-posts.php`, `posts-list.php`, `template-query-loop.php` (archive, search, home and index templates use the last one).
- Saved content: the front page and `/lopinat/` hold inline copies of the pattern markup, so their content is updated too. Before writing, diff against the latest revision so editor edits are not overwritten.

## Left to the builder

- Exact image width within 18–20rem and the radius token, judged against the live page.
- `alt`: the block uses the attachment's own alt text (core behaviour when `isLink` is false). The image sits outside the link, so it does not change the link's accessible name. No filter to blank it.
