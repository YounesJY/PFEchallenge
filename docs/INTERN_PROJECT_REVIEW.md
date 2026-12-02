# Review of the Médiathèque Project

**Review type:** independent, read-only technical review
**Date:** 2 December 2026
**Scope:** repository, specifications, documentation, Git history, configuration, domain code, and automated checks.

## Review criteria

The project was assessed using the challenge rubric and the following engineering criteria:

1. **Requirements coverage** — all five project levels, the stated domain rules, and the required deliverables.
2. **Domain modelling and lifecycle integrity** — correctness of state transitions for copies, loans, reservations, transfers, penalties, and imports.
3. **Architecture and maintainability** — separation of business rules from controllers/templates, clarity, consistency, and migration hygiene.
4. **Testing and verification** — relevance of tests to critical paths, not merely their count or green status.
5. **Security and operational reliability** — authentication/authorization, secrets, error classification, concurrency, and deployment behavior.
6. **Delivery quality and process** — Docker reproducibility, documentation, fixtures, and Git history.

This is not a formal grade. It distinguishes verified strengths, confirmed defects, and reasonable trade-offs for a student/demo deployment.

## Evidence verified

- `php bin/phpunit`: **77 tests, 2,563 assertions, 0 failures**.
- `doctrine:schema:validate`: mapping correct and database schema in sync.
- `lint:twig templates/`: **64 Twig templates valid**.
- The Git history is linear and coherent, with conventional messages, delivery tags, and AI-assistance disclosure.

`doctrine:migrations:diff` reports “No changes detected”; its non-zero exit status is expected from this Doctrine command in that condition, not evidence of a mapping problem.

## Overall assessment

The project is substantially stronger than a typical intern submission in scope, documentation, interface polish, and implementation breadth. An indicative result against the challenge rubric would be **approximately 82–88 / 100 before any AI-trace bonus**.

The most important qualification is that several high-risk circulation paths are untested and contain confirmed lifecycle defects. The application is therefore not fully reliable despite the green suite.

## Strengths

- The Work → Edition → Copy model is sensible and availability is tracked at copy/site level.
- Contributor roles, FIFO reservation ordering, subscription-plan quotas, and explicit enums are thoughtful modelling choices.
- Business rules are generally located in dedicated services rather than controllers or Twig.
- Documentation is unusually thorough: design decisions, model rationale, installation, handoff, demo data, and screenshots are all present.
- Fixtures are realistic enough to support a credible demonstration.
- Docker Compose includes the application, MySQL, and an asynchronous Messenger worker.
- Git commits are understandable, incremental, and document AI use rather than concealing it.

## Findings requiring correction

### 1. Critical — a ready reservation cannot be fulfilled at checkout

When a returned copy is assigned to the first requester, it becomes `ON_HOLD`. Checkout then rejects every copy that is not `AVAILABLE` before it looks up whether the member owns the ready reservation. Therefore the intended fulfillment code cannot be reached for the held copy.

Evidence:

- `Copy::isAvailable()` only returns true for `AVAILABLE` copies: [src/Entity/Copy.php](../src/Entity/Copy.php#L258).
- Checkout rejects a non-available copy: [src/Service/LoanService.php](../src/Service/LoanService.php#L58).
- The ready reservation is only considered afterwards: [src/Service/LoanService.php](../src/Service/LoanService.php#L92).
- Promotion makes the reserved copy `ON_HOLD`: [src/Service/ReservationService.php](../src/Service/ReservationService.php#L173).

Impact: a member arriving to collect a ready reservation cannot borrow the copy through the normal loan workflow.

Recommended correction: locate and lock the ready reservation first; allow `ON_HOLD` only if its held copy and member exactly match the checkout. Reject all other held copies. Add a functional test for promotion → checkout → reservation fulfilled.

### 2. Critical — a requested transfer does not reserve the copy and can conflict with a loan

For a cross-site reservation, the service creates a `REQUESTED` transfer while leaving the copy available. The copy can then be loaned before dispatch. `ship()` subsequently changes its status to `IN_TRANSIT` without checking whether an active loan exists.

Evidence:

- Cross-site promotion requests a transfer but does not change the copy or reservation state: [src/Service/ReservationService.php](../src/Service/ReservationService.php#L160).
- Transfer request persists the transfer only: [src/Service/TransferService.php](../src/Service/TransferService.php#L60).
- Shipment unconditionally changes the copy to `IN_TRANSIT`: [src/Service/TransferService.php](../src/Service/TransferService.php#L76).

Impact: an active loan and an in-transit transfer may coexist for one copy, producing an impossible physical state.

Recommended correction: introduce an explicit allocation/transfer-reserved state or otherwise block new loans once a reservation transfer is requested. Lock and refresh both transfer and copy for every transfer transition, and verify the copy has no active loan before shipment.

### 3. High — one remote reservation can generate multiple transfers

While a transfer for a remote reservation is requested, its reservation stays `PENDING`. If another copy of the same work is returned, the queue query can select that same pending reservation and request a second transfer for a different copy.

Evidence:

- The reservation remains pending after the transfer request: [src/Service/ReservationService.php](../src/Service/ReservationService.php#L155).
- `findNextPendingForWork()` therefore remains eligible for subsequent promotions: [src/Repository/ReservationRepository.php](../src/Repository/ReservationRepository.php#L56).

Impact: redundant transfer work and potentially misleading operational records.

Recommended correction: represent allocation-to-transfer explicitly, or query only reservations with no open transfer. Add a test with two returned copies and one remote pending reservation.

### 4. High — hold expiry is manual, not lazy-on-access

The expiry service exists, but no normal reservation, loan, catalogue, or queue operation invokes it. Expired holds remain `READY` and their copies remain unavailable until an administrator explicitly triggers the expiry action.

Evidence:

- Expiry is implemented in [src/Service/ReservationService.php](../src/Service/ReservationService.php#L120).
- Promotion selects only `PENDING` reservations: [src/Service/ReservationService.php](../src/Service/ReservationService.php#L149).

Impact: an expired hold can block a copy and subsequent patrons indefinitely in normal use.

Recommended correction: expire the relevant holds before availability and queue operations, or introduce a scheduled expiry job. Add an integration test that accesses a work with an expired hold and verifies the next member can be promoted.

### 5. Medium — Open Library service outages are misclassified as missing records

The stated behavior says a network outage should log `ERROR`. The client catches all transport, HTTP, and JSON failures and returns `null`; the importer interprets that as `NOT_FOUND`.

Evidence:

- Broad error handling returns `null`: [src/Service/OpenLibraryClient.php](../src/Service/OpenLibraryClient.php#L40).
- A null result is logged as `NOT_FOUND`: [src/Service/OpenLibraryImporter.php](../src/Service/OpenLibraryImporter.php#L84).

Impact: staff cannot distinguish an ISBN absent from Open Library from an operational outage, and automated retry behavior cannot be sensibly designed.

Recommended correction: return a typed result or throw a dedicated remote-service exception. Persist `ERROR` for transport/5xx/invalid-response failures and reserve `NOT_FOUND` for a valid empty Open Library response.

### 6. Medium — migration history creates the Messenger table twice

The initial migration already creates `messenger_messages`; the later migration claims to create it again with `IF NOT EXISTS` and different indexes.

Evidence:

- Initial creation: [migrations/Version20261201230000.php](../migrations/Version20261201230000.php#L42).
- Later duplicate creation: [migrations/Version20261202140000.php](../migrations/Version20261202140000.php#L25).

Impact: fresh installs work by accident, but the migration history is misleading and its down path does not accurately reverse the historical schema. This weakens confidence in future migrations.

Recommended correction: never edit an already-applied migration in normal project evolution. For this pre-submission repository, regenerate and test a clean, internally consistent migration sequence; otherwise document the historical anomaly and add a corrective migration only.

### 7. Medium — demo runtime settings should not be presented as production hardening

Compose supplies a known fallback `APP_SECRET`, mounts the complete source tree writable into the app and worker containers, downloads the latest Composer executable, and installs dependencies at container startup.

Evidence:

- Predictable fallback secret: [compose.yaml](../compose.yaml#L15).
- Writable source bind mount: [compose.yaml](../compose.yaml#L19).
- Unpinned Composer download: [Dockerfile](../Dockerfile#L33).

Impact: acceptable for a local grading demo, but not secure or reproducible enough for a real production deployment.

Recommended correction: fail fast without `APP_SECRET`; build an immutable image that copies code and installs locked dependencies at build time; run non-root where feasible; remove bind mounts from the production profile.

## Testing critique

The suite is real and valuable, but its coverage is strongest around happy-path outcomes and controller access. It misses the state-machine boundaries where the defects above occur.

Priority tests to add:

1. Returned copy promoted to `READY` → rightful member checks out the same `ON_HOLD` copy → reservation becomes `FULFILLED`.
2. Different member attempts to check out another member’s held copy → refused.
3. Requested transfer → attempted loan → shipment; assert that impossible combinations are refused.
4. Two candidate returns for one remote reservation → exactly one transfer/allocation.
5. Expired ready reservation → next pending reservation promotion without manual administration.
6. HTTP 404/empty payload versus timeout/5xx/malformed JSON → `NOT_FOUND` versus `ERROR`.
7. Two simultaneous imports for the same ISBN → one created edition and a controlled conflict outcome for the other.

## Process critique

The delivery process was broadly strong: modelling choices were documented, commits are narrow and descriptive, AI usage is acknowledged, and verification was performed repeatedly.

The main lesson is that **a green test count is not equivalent to workflow correctness**. For a circulation system, the test plan should be built as a state-transition matrix: every status, every allowed transition, every rejected transition, and every competing action. That would likely have exposed the reservation checkout and transfer defects before release.

## Suggested review questions for primary agents

1. Reproduce the ready-reservation checkout flow and confirm whether `ON_HOLD` is intentionally excluded from loans.
2. Reproduce a requested transfer followed by a loan and shipment of the same copy.
3. Determine the intended reservation state while a cross-site transfer is open.
4. Confirm whether “lazy expiry” means an admin action or automatic expiry during normal reads/writes.
5. Confirm expected import-log semantics for a valid Open Library miss versus a failed remote request.
6. Decide whether the submission should optimize for a local demo or claim production-grade operational security.

## Traitement (2026-12-02)

| # | Statut | Correctif |
|---|---|---|
| 1 | Corrigé | `LoanService::borrow` honore la réservation `READY` avec son propre exemplaire `ON_HOLD` ; tout autre exemplaire est refusé ; test fonctionnel de collecte et de refus. |
| 2 | Corrigé | Statut `ALLOCATED` à la demande de transfert, exigé à l'expédition, libéré à l'annulation ; contrôle du prêt actif ; tests. |
| 3 | Corrigé | La file FIFO ignore les réservations ayant déjà un transfert ouvert ; test à deux exemplaires. |
| 4 | Corrigé | `expireHolds()` appelé par la liste, la fiche et l'espace adhérent ; test HTTP d'expiration. |
| 5 | Corrigé | `OpenLibraryUnavailableException` → `ERROR` ; `NOT_FOUND` réservé à une réponse valide sans notice ; tests. |
| 6 | Corrigé | Seconde migration supprimée, la migration initiale porte la table ; migration unique vérifiée. |
| 7 | Documenté | Section « Limites de déploiement » dans `README.md`. |

La suite passe de 77 à 87 tests et 2 592 assertions.
