# Handoff

## Goal
Scaffold the Docker + Symfony 7.4 + MySQL 8 foundation and write `docs/MODELE.md` + `docs/DECISIONS.md` (Level 1 modeling before coding).

## Done
- Extracted challenge specs (Markdown + PDF) into `docs/enonce/`.
- Added concise `AGENTS.md` aligned with `YounesJY/AI-Workflow`.
- Added OpenCode v2 custom subagents in `.opencode/agents/` (`domain-architect`, `symfony-tester`, `reviewer`).
- Initialized Git repository on `main`.

## Next
1. Confirm `docker compose` (or `docker-compose`) is installed on the host.
2. Scaffold `compose.yaml`, `Dockerfile`, `.env.example`, and Symfony 7.4 skeleton.
3. Author `docs/MODELE.md` (Mermaid ERD) and `docs/DECISIONS.md` (answer the 5 *Questions à trancher*).
4. Implement Level 1 entities, migrations, and `DoctrineFixtures`.

## Decisions
- Selected **Sujet 4 — Gestion d'un réseau de médiathèques**.
- Frontend: Twig + Symfony UX (Stimulus + Turbo) + AssetMapper + Tailwind/Bootstrap.
- Runtime: Standard host Docker Compose (no DinD) so Level 5 works on any clean machine with `docker compose up`.

## Files
- `AGENTS.md`
- `.opencode/agents/domain-architect.md`
- `.opencode/agents/symfony-tester.md`
- `.opencode/agents/reviewer.md`
- `docs/enonce/md/00-demarche.md`
- `docs/enonce/md/sujet-4-mediatheque.md`
