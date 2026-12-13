# Article list featured image Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show each article's featured image at the right end of the article list rows, replacing the arrow.

**Architecture:** The three list patterns share one row (`.latest-posts__row` group). A core `post-featured-image` block replaces the `core/icon` arrow in that row, configured with block settings. `style.css` loses the icon rules and gains the mobile layout for the image. The front page and `/lopinat/` hold inline copies of the row markup, so their saved content gets the same swap.

**Tech Stack:** WordPress 7.2 block theme (patterns in PHP, `theme.json`), plain CSS built with postcss/cssnano, wp-env locally, WP-CLI / ketunkoti MCP for content.

**Spec:** `docs/superpowers/specs/2026-12-13-article-list-featured-image-design.md`

## Global Constraints

- No excerpt, no category eyebrow, no grid layout.
- Block settings over custom classes; CSS only for what blocks cannot express.
- Image: `aspectRatio` `3/2`, `sizeSlug` `medium_large`, `isLink` false, fixed flex width `18rem`, border radius `8px` (same as the home cards).
- Mobile (≤600px): image full width, above date and title.
- PHP: plain WPCS, tabs (not MEOM-default). Run `nvm use` before npm.
- Before writing page content, diff against the page's latest revision; never overwrite editor edits.
- Sami commits; no commit steps run by the agent.

## Review Focus

- Article without a featured image: the row must look like today minus the arrow (title fills, no empty box, no gap at the end).
- Long title that wraps to three lines next to the image: date and title stay top-aligned, image does not squash below `18rem`.
- Editor: patterns and both pages open without "This block contains unexpected or invalid content".
- Keyboard: tabbing to a row still shows the row outline; clicking the image opens the article.
- Very narrow screen (320px): image full width, no horizontal scroll.

---

### Task 1: Image in the row (patterns + CSS)

**Files:**
- Modify: `themes/ketunkoti/patterns/latest-posts.php` (the `wp:icon` line in the row)
- Modify: `themes/ketunkoti/patterns/posts-list.php` (same)
- Modify: `themes/ketunkoti/patterns/template-query-loop.php` (same)
- Modify: `themes/ketunkoti/style.css:510-608` (Post list rows section)
- Build: `themes/ketunkoti/style.min.css`

**Interfaces:**
- Produces: the exact row block markup Task 2 copies into page content:
  `<!-- wp:post-featured-image {"aspectRatio":"3/2","sizeSlug":"medium_large","style":{"layout":{"selfStretch":"fixed","flexSize":"18rem"},"border":{"radius":"8px"},"spacing":{"margin":{"top":"0","bottom":"0"}}}} /-->`

- [ ] **Step 1: Baseline check.** `npm run start` (wp-env), open `/`, `/lopinat/` and a category archive in the browser; screenshot each list for comparison.

- [ ] **Step 2: Swap the block in the three patterns.** Replace the `wp:icon` arrow line with the `post-featured-image` line above. Update each pattern's `Description:` header to say "title and featured image" instead of "title and an arrow".

- [ ] **Step 3: Update `style.css`.**
  - Remove every `.latest-posts__row .wp-block-icon` rule (base, hover/focus-within transform, reduced-motion).
  - Update the section comment: the row ends with the featured image, not the arrow.
  - Inside the existing `@media (max-width: 600px)` block add: `.latest-posts__row .wp-block-post-featured-image { order: -1; flex-basis: 100%; width: 100%; }` (beats the inline fixed width; add `!important` only if the inline style wins).

- [ ] **Step 4: Build.** `cd themes/ketunkoti && nvm use && npm run build`. Expected: `style.min.css` rewritten, no errors.

- [ ] **Step 5: Verify front end** (wp-env, archive template uses `template-query-loop`): image right at 1400px; row with no featured image has no empty box; 3-line title stays top-aligned; at 375px and 320px the image is full width above the date; tab focus outlines the row; clicking the image opens the post.

- [ ] **Step 6: Verify editor.** Insert each pattern in a draft page; no invalid-block warnings; the image block shows its settings (aspect ratio 3:2, width 18rem).

- [ ] **Step 7: Lint.** `npm run lint:php`. Expected: no new errors in the three patterns.

### Task 2: Page content copies (local)

**Files:** none in the repo; WordPress content of the front page and `/lopinat/` in wp-env.

**Interfaces:**
- Consumes: the `post-featured-image` markup from Task 1.

- [ ] **Step 1: Find the copies.** `npx wp-env run cli wp post list --post_type=page --fields=ID,post_name` and `wp option get page_on_front`; `grep -c 'latest-posts__row'` on each page's `post_content`.

- [ ] **Step 2: Check for editor edits.** For each page, diff `post_content` against its latest revision (`wp post list --post_type=revision --post_parent=<ID>`). If they differ, stop and show Sami.

- [ ] **Step 3: Swap the block.** Replace each `<!-- wp:icon {"icon":"core/arrow-right",...} /-->` inside `latest-posts__row` with the Task 1 markup; write back with `wp post update <ID> <file>`. Leave everything else byte-identical.

- [ ] **Step 4: Verify.** Front page and `/lopinat/` render the images; both pages open in the editor without invalid-block warnings.

### Task 3: Production content (after the theme is deployed)

**Files:** none; production content via the ketunkoti production MCP.

- [ ] **Step 1: Wait for deploy.** Sami merges and deploys the theme change first; otherwise production pages show image blocks styled by the old CSS (no mobile rule, icon CSS gone only after deploy).

- [ ] **Step 2: Read and diff.** `seravo-ai-assistant-get-post` for the front page and `/lopinat/`; `list-revisions` / `compare-revision` to confirm no unsaved editor work differs from what is about to be replaced.

- [ ] **Step 3: Swap and save.** Same replacement as Task 2 Step 3 via `seravo-ai-assistant-update-post`. If MCP cannot do it, name the missing ability before any WP-CLI fallback.

- [ ] **Step 4: Verify** both pages on production at desktop and mobile widths.
