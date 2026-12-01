# AGENTS.md — PFE Challenge (Sujet 4 : Réseau de Médiathèques)

## 1. Project Goal & Deadline

Build a complete web application for **Sujet 4 — Gestion d'un réseau de médiathèques** (2 neighborhood libraries, ~8,000 items across books/comics/DVD, ~1,500 members).
- **Deadline:** Wednesday 2026-12-02 22:00 (Morocco time).
- **Full Specs:** `docs/enonce/md/00-demarche.md` and `docs/enonce/md/sujet-4-mediatheque.md` (PDF equivalents in `docs/enonce/pdf/`). Read them before proposing schema or rule changes.

## 2. Stack & Architecture (Fixed)

- **Backend:** Symfony 7.4, PHP 8.2+ (8.3 recommended), Doctrine ORM + Migrations, MySQL 8.
- **Frontend:** Twig + Symfony UX (Stimulus + Turbo) + AssetMapper + Tailwind/Bootstrap.
- **Runtime:** Docker Compose (`compose.yaml` with `app` / FrankenPHP or PHP-FPM+Nginx, `db` MySQL 8). Host has no local PHP/Composer; **all PHP/Symfony/test commands run inside containers** (standard Docker Compose, not DinD).
- **Domain Layers:** Keep business rules (loan quotas, FIFO reservations, renewal blocking, late penalties, damaged/lost handling, inter-site transfers) in dedicated Symfony Services (`src/Service/`), **not** inside controllers or Twig templates.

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

## 5. Commands (Verify & Update When Scaffolded)

- Start stack: `docker compose up -d --build` (or `docker-compose up -d --build` if Compose v2 standalone binary)
- Symfony console: `docker compose exec app php bin/console <cmd>`
- Migrations & fixtures: `docker compose exec app php bin/console doctrine:migrations:migrate -n` & `doctrine:fixtures:load -n`
- Schema & lint checks: `docker compose exec app php bin/console doctrine:schema:validate` & `lint:twig templates/`
- Run tests: `docker compose exec app php bin/phpunit`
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
- **Never invent schema or API behavior:** Read the actual entity/migration/Open Library response first.
- **Do not write code before Level 1 modeling decisions are recorded** in `docs/MODELE.md` and `docs/DECISIONS.md`.

## IMPORTANT NOTES

- Project initialized on 2026-12-01; Symfony 7.4 skeleton and Docker stack not yet scaffolded (next slice: Session 1).
- Keep this file accurate and under 150 lines as `compose.yaml` and scripts solidify.
