# AGENTS.md — PFE Challenge (Sujet 4 : Réseau de Médiathèques)

## 1. Project Goal & Deadline

Build a complete web application for **Sujet 4 — Gestion d'un réseau de médiathèques** (2 neighborhood libraries, ~8,000 items across books/comics/DVD, ~1,500 members).
- **Deadline:** Wednesday 2026-12-02 22:00 (Morocco time).
- **Full Specs:** `docs/enonce/md/00-demarche.md` and `docs/enonce/md/sujet-4-mediatheque.md` (PDF equivalents in `docs/enonce/pdf/`). Read them before proposing schema or rule changes.

## 2. Stack & Architecture (Fixed)

- **Backend:** Symfony 7.4, PHP 8.4 (Alpine `php84`), Doctrine ORM + Migrations, MySQL 8.4 (utf8mb4). App served by PHP's built-in server on `http://localhost:8000`; `db` is not published on the host.
- **Frontend:** Twig + Symfony UX (Stimulus + Turbo) + AssetMapper + **Bootstrap 5.3** vendored in `assets/vendor/` (no Node, no build step).
- **Runtime:** Docker Compose (`compose.yaml` with `app` PHP 8.4 Alpine + `db` MySQL). Host has no PHP/Composer; **all PHP/Symfony/test commands run inside containers** (`docker compose exec app …`). Compose v2 required: `sudo apt install docker-compose` (or the CLI plugin binary in `~/.docker/cli-plugins/`).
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

## 3. Cumulative Roadmap (Ship Clean Levels First)

1. **Level 1 — Modéliser:** Domain entities (Works, Editions, Copies, Sites, Members, SubscriptionPlans, Loans, Reservations, Transfers, Penalties), migrations, realistic `DoctrineFixtures`, CRUD back-office.
2. **Level 2 — Règles:** Enforce tier quotas/durations, FIFO reservation queue on return, renewal blocked when reserved, late penalties, lost/damaged copy states, DB transactions for critical state changes, PHPUnit tests.
3. **Level 3 — Produit:** Auth & roles (`ROLE_ADHERENT`, `ROLE_BIBLIOTHECAIRE`, `ROLE_ADMIN`), public catalog search, member portal (loans, reservations, history), librarian dashboard & stats (turnover rate, top borrowed, never borrowed).
4. **Level 4 — API Externe:** Open Library API integration by ISBN (title, authors, publisher, cover) — single & batch import handling incomplete/conflicting metadata.
5. **Level 5 — Livrer:** Single-command `docker compose up` + auto/one-command migrations & fixtures + `INSTALL.md` tested from scratch.

## 4. Repo Deliverables (Required by Grading Rubric)

- `README.md` (chosen subject, levels reached, working features, known gaps, launch instructions)
- `docs/MODELE.md` (Mermaid ERD + modeling rationale)
- `docs/DECISIONS.md` (dated decisions + justified answers to the 5 *"Questions à trancher"* in `docs/enonce/md/sujet-4-mediatheque.md`)
- `tests/` (automated unit + integration/functional tests)
- `.env.example` (no secrets), `INSTALL.md` (Level 5), `compose.yaml`, `Dockerfile`
- **External deliverables (candidate prepares before submission):** 1-page PDF concept note + sanitized AI traces ZIP (`LISEZMOI.md` + exported sessions/configs).

## 5. Commands

- First run: `sudo apt install docker-compose` then `docker compose version` (host has no Compose by default).
- Start stack: `docker compose up -d --build`; logs: `docker compose logs -f app`; shell: `docker compose exec app sh`.
- Symfony console: `docker compose exec app php bin/console <cmd>`
- Migrations & fixtures: `docker compose exec app php bin/console doctrine:migrations:migrate -n` & `doctrine:fixtures:load -n`
- Schema & lint checks: `docker compose exec app php bin/console doctrine:schema:validate` & `lint:twig templates/`
- Run tests: `docker compose exec app php bin/phpunit` (suites `tests/Unit` and `tests/Integration` need no database; `tests/Functional` uses `mediatheque_test`).
- Composer: `docker compose exec app composer require <pkg>`
- Fresh-install check (Level 5): `docker compose down -v && docker compose up -d --build`
- Export AI trace (sanitized): `opencode session export <session-id> --sanitize`

## 6. AI Workflow & Context Rules (from YounesJY/AI-Workflow)

- **Plan before Build:** Start unfamiliar or risky slices in OpenCode `Plan` agent (`Shift+Tab`). Ask clarifying questions before editing.
- **One feature per session:** Finish one small slice (e.g., Level 1 entities -> commit -> new session). Update `docs/HANDOFF.md` at session end; never mix unrelated work in one long session to prevent context rot.
- **Subagent delegation (OpenCode `subagent` tool, NOT `@` mentions):**
  - Use built-in `Explore` for codebase/spec lookup.
  - Delegate to project custom subagents in `.opencode/agents/`:
    - `domain-architect`: verify schema/rules against `docs/enonce/` and `docs/DECISIONS.md`.
    - `symfony-tester`: run PHPUnit and Doctrine schema validation inside Docker and report exact errors.
    - `reviewer`: inspect diffs for Symfony 7.4 correctness, transaction safety, and missing tests before committing.
- **Verify everything:** Never trust a subagent summary blindly—inspect the diff and run `php bin/phpunit` after every change.

## 7. Hard Rules (Non-Negotiable)

- **Git history is graded (15 pts):** Commit frequently with clear messages. **NEVER** `git rebase`, `git commit --amend`, squash, or `git push --force` on `main`. Signal AI-assisted commits (e.g., `Co-authored-by:` or commit body note).
- **Never commit secrets:** Keep `.env.local` and API tokens out of Git and AI trace exports.
- **Never invent schema or API behavior:** Read the actual entity/migration/Open Library response first. The initial migration was generated from the mapping with `doctrine:schema:create --dump-sql` (see `docs/DECISIONS.md` §12) because MySQL was unavailable; it must be confirmed with `doctrine:migrations:diff` (expect "no changes") as soon as the database runs.
- **Do not write code before Level 1 modeling decisions are recorded** in `docs/MODELE.md` and `docs/DECISIONS.md`.

## IMPORTANT NOTES

- Status: Session 2 done — Level 1 code complete (17 entities, 16 enums, initial migration, 3 fixture sets, back-office CRUD under `/admin`, unit + in-memory integration tests). **Pending:** end-to-end MySQL verification (`migrations:migrate`, `fixtures:load`, `schema:validate` in sync) blocked by the `mysql:8.4` image not downloading. Next slice: Session 3 = Level 2 business rules in `src/Service/`.
- Runtime reality: PHP 8.4 on Alpine + built-in server (not FrankenPHP) and Compose installed as a local CLI plugin — both documented in `docs/DECISIONS.md` §2/§10/§11. The development uplink is ~40 KB/s: avoid pulling large images or rebuilding without cache.
- Keep this file accurate and under 150 lines as `compose.yaml` and scripts solidify.
