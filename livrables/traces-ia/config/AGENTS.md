# AGENTS.md — PFE Challenge (Sujet 4 : Réseau de Médiathèques)

## 1. Project Goal & Deadline

Build a complete web application for **Sujet 4 — Gestion d'un réseau de médiathèques** (2 neighborhood libraries, ~8,000 items across books/comics/DVD, ~1,500 members).
- **Deadline:** Wednesday 2026-12-02 22:00 (Morocco time).
- **Full Specs:** `docs/enonce/md/00-demarche.md` and `docs/enonce/md/sujet-4-mediatheque.md` (PDF equivalents in `docs/enonce/pdf/`). Read them before proposing schema or rule changes.

## 2. Stack & Architecture (Fixed)

- **Backend:** Symfony 7.4, PHP 8.4 (Alpine `php84`), Doctrine ORM + Migrations, MySQL 8.4 (utf8mb4). App served by PHP's built-in server on `http://localhost:8000`; `db` is not published on the host.
- **Frontend:** Twig + Symfony UX (Stimulus + Turbo) + AssetMapper + **Bootstrap 5.3** vendored in `assets/vendor/` (no Node needed by the app; Node is used only for the skills CLI). Design tokens and component overrides live in `assets/styles/app.css`; **Literata** and **Public Sans** are self-hosted in `assets/fonts/` (no CDN). Keep new screens consistent with `docs/DESIGN.md` (tokens, type, components) and `docs/DECISIONS.md` §17.
- **Runtime:** Docker Compose with **three services**: `app` (PHP 8.4 Alpine, built-in server), `db` (MySQL 8.4), `worker` (`messenger:consume`, async imports). Host has no PHP/Composer; **all PHP/Symfony/test commands run inside containers** (`docker compose exec app …`). Compose v2 required: `sudo apt install docker-compose` (or the CLI plugin binary in `~/.docker/cli-plugins/`).
- **Domain Layers:** Keep business rules (loan quotas, FIFO reservations, renewal blocking, late penalties, damaged/lost handling, inter-site transfers) in dedicated Symfony Services (`src/Service/`), **not** inside controllers or Twig templates.

### 2.1 Domain invariants (locked — see `docs/DECISIONS.md`)

- Catalogue à trois niveaux : **Work → Edition → Copy**; availability is per Copy per Site, never a flag on Work/Edition.
- Reservations target the **Work**; FIFO by `requestedAt, id` with a computed rank (no stored position); hold = **3 days**, lazily expired.
- Reservations are **network-wide**; `Reservation.pickupSite` is required, `Member.homeSite` is informational only.
- Penalties are **suspension-based** (`suspensionDays`); money is recorded but no payment flow.
- Quotas live **only** on `SubscriptionPlan`; `Member` carries its current subscription (no history table).
- **Open Library only proposes**: catalogue wins, ISBN-13 is the sole match key, no auto-overwrite.
- Fixtures target **~300 works / ~700 copies** (the spec asks for "quelques centaines", not 8 000).
- No raw `CHECK` constraints or generated columns: `doctrine:schema:validate` must stay green.

## 3. Cumulative Roadmap — all five levels delivered (2026-12-02)

1. **Level 1 — Modéliser:** Domain entities (Works, Editions, Copies, Sites, Members, SubscriptionPlans, Loans, Reservations, Transfers, Penalties), migrations, realistic `DoctrineFixtures`, CRUD back-office.
2. **Level 2 — Règles:** Enforce tier quotas/durations, FIFO reservation queue on return, renewal blocked when reserved, late penalties, lost/damaged copy states, DB transactions for critical state changes, PHPUnit tests.
3. **Level 3 — Produit:** Auth & roles (`ROLE_ADHERENT`, `ROLE_BIBLIOTHECAIRE`, `ROLE_ADMIN`), public catalog search, member portal (loans, reservations, history), librarian dashboard & stats (turnover rate, top borrowed, never borrowed).
4. **Level 4 — API Externe:** Open Library API integration by ISBN (title, authors, publisher, cover) — single & batch import handling incomplete/conflicting metadata.
5. **Level 5 — Livrer:** Single-command `docker compose up` + auto/one-command migrations & fixtures + `INSTALL.md` tested from scratch.

Status: levels 1–5 shipped and verified in production mode, including async batch import, the design system and the delivery documents. Current phase: **final delivery and polish** — see `docs/HANDOFF.md` for the verified checklist and optional next steps.

## 4. Repo Deliverables (Required by Grading Rubric)

- `README.md` (chosen subject, levels reached, working features, known gaps, launch instructions)
- `docs/MODELE.md` (Mermaid ERD + modeling rationale)
- `docs/DECISIONS.md` (dated decisions + justified answers to the 5 *"Questions à trancher"* in `docs/enonce/md/sujet-4-mediatheque.md`)
- `tests/` (automated unit + integration/functional tests)
- `.env.example` (no secrets), `INSTALL.md` (Level 5), `compose.yaml`, `Dockerfile`
- `docs/DESIGN.md` (design system) and `docs/PARCOURS.md` (study order, interview answers, demo script, delivery checklist)
- **External deliverables:** 1-page PDF concept note (`livrables/note-de-concept.pdf`) and sanitized AI traces ZIP (`livrables/traces-ia.zip`, sources in `livrables/traces-ia/`) — both prepared.

## 5. Commands

- First run: `sudo apt install docker-compose` then `docker compose version` (host has no Compose by default).
- Start stack: `docker compose up -d --build` (serves **prod**: compiled assets, error pages, no debug toolbar). Development mode: `MEDIATHEQUE_ENV=dev MEDIATHEQUE_DEBUG=1 docker compose up -d`. Logs: `docker compose logs -f app`; shell: `docker compose exec app sh`.
- After editing templates/config in prod mode: `docker compose restart app` (the entrypoint clears and warms the cache, then compiles AssetMapper).
- Symfony console: `docker compose exec app php bin/console <cmd>`
- Migrations & fixtures: `docker compose exec app php bin/console doctrine:migrations:migrate -n`; fixtures ship in a dev bundle, so load them with `--env=dev` (same database): `doctrine:fixtures:load -n --env=dev`. For the test database add `--env=test`.
- Schema & lint checks: `docker compose exec app php bin/console doctrine:schema:validate` & `lint:twig templates/`
- Ad-hoc SQL: `docker compose exec app php bin/console dbal:run-sql "SELECT …"` (`doctrine:query:sql` does not exist in this DoctrineBundle).
- Run tests: `docker compose exec app php bin/phpunit` (suites `tests/Unit` and `tests/Integration` need no database; `tests/Functional` uses `mediatheque_test` and **skips** with an explicit message when MySQL is unreachable, so a green run needs the stack up).
- Worker (async imports): `docker compose logs -f worker`; restart with `docker compose restart worker`.
- Composer: `docker compose exec app composer require <pkg>`
- Fresh-install check (Level 5): `docker compose down -v && docker compose up -d --build`
- Export AI trace (sanitized): `opencode session export <session-id> --sanitize`, then refresh `livrables/traces-ia.zip`.

## 6. AI Workflow & Context Rules (from YounesJY/AI-Workflow)

- **Plan before Build:** Start unfamiliar or risky slices in OpenCode `Plan` agent (`Shift+Tab`). Ask clarifying questions before editing.
- **One feature per session:** Finish one small slice (e.g., Level 1 entities -> commit -> new session). Update `docs/HANDOFF.md` at session end; never mix unrelated work in one long session to prevent context rot.
- **Subagent delegation (OpenCode `subagent` tool, NOT `@` mentions):**
  - Use built-in `Explore` for codebase/spec lookup.
  - Delegate to project custom subagents in `.opencode/agents/`:
    - `domain-architect`: verify schema/rules against `docs/enonce/` and `docs/DECISIONS.md`.
    - `symfony-tester`: run PHPUnit and Doctrine schema validation inside Docker and report exact errors.
    - `reviewer`: inspect diffs for Symfony 7.4 correctness, transaction safety, and missing tests before committing.
- **Verify everything:** Never trust a subagent summary blindly. Inspect the diff and run `docker compose exec app php bin/phpunit` after every change.
- **Skills (load with the `skill` tool):**
  - `frontend-design` — installed globally in `~/.agents/skills/frontend-design`. Use it for any new screen or redesign; pair it with `docs/DESIGN.md` (tokens, type, components) and `docs/DECISIONS.md` §17.
  - `no-ai-slop` — writing and editing (docs, UI copy).
  - Install more with `npx skills add <package> -g -a opencode`. Node 22 is installed locally in `~/.local/node` (linked in `~/.local/bin`) **only** for this CLI; the app needs no Node.
- **Browser QA (Chrome DevTools MCP):** configured globally in `~/.config/opencode/opencode.json` (`opencode mcp list`, `opencode reload`), launched with the system Chromium (`--executablePath /usr/bin/chromium`, headless, isolated, no sandbox). Use it to test real JS (stateless CSRF forms), the mobile menu, console/network errors and Lighthouse before a release.

## 7. Hard Rules (Non-Negotiable)

- **Git history is graded (15 pts):** Commit frequently with clear messages. **NEVER** `git rebase`, `git commit --amend`, squash, or `git push --force` on `main`. Signal AI-assisted commits (e.g., `Co-authored-by:` or commit body note).
- **Never commit secrets:** Keep `.env.local` and API tokens out of Git and AI trace exports.
- **Never invent schema or API behavior:** Read the actual entity/migration/Open Library response first. The initial migration was generated from the mapping with `doctrine:schema:create --dump-sql` (see `docs/DECISIONS.md` §12) and is now confirmed by `doctrine:migrations:diff` ("no changes", §16); any further mapping change needs a **new** migration.
- **MySQL reserved words:** `Copy.condition` is stored in the `copy_condition` column for that reason. Check new column names against MySQL 8 reserved words before migrating.
- **Do not write code before Level 1 modeling decisions are recorded** in `docs/MODELE.md` and `docs/DECISIONS.md`.
- **Branch model (solo project):** trunk-based on `main`, no `develop` branch and no PR approval gate. The team Git Flow guide (`feature/* → develop → main`, four approvals, release meeting) does not apply: one contributor, a linear graded history already published, and tagged releases (`v1.0.0`, `v1.0.1`). Commit messages follow `type(scope): imperative description`; pushed work is merged, never rebased; `main` is never force-pushed. Revisit only if the project gains contributors (see `docs/DECISIONS.md` §20).

## IMPORTANT NOTES

- Status: **all levels delivered and verified on MySQL 8.4** — 77 tests / 2 563 assertions green, `schema:validate` in sync, `migrations:diff` empty, fresh-volume `docker compose up` loads migrations + fixtures automatically. Entry points: `/catalogue`, `/mon-compte`, `/admin`, `/admin/imports`.
- MySQL reality: the `mysql:8.4` image was fetched blob by blob from the registry and loaded with `docker load` (artifacts in `/home/unisjy/mysql-image/`); `docker pull` still resets on this uplink, so do not delete the loaded image casually. `docker/mysql-init.sh` creates `mediatheque_test` on a fresh volume only.
- Runtime reality: PHP 8.4 on Alpine + built-in server (not FrankenPHP) and Compose installed as a local CLI plugin — both documented in `docs/DECISIONS.md` §2/§10/§11. The demo now serves **prod** (`MEDIATHEQUE_ENV=prod`, no debug toolbar); see §18 for the variables and the AssetMapper compile step.
- Interface: Literata + Public Sans self-hosted, cool paper/ink/stamp-blue, catalogue as record rows, site-colour dots. The rules are in `docs/DESIGN.md`; the rationale in `docs/DECISIONS.md` §17. UI work should start by loading the `frontend-design` skill.
- Keep this file accurate and under 150 lines as `compose.yaml` and scripts solidify.
