# CLAUDE.md

@AGENTS.md

Claude Code notes, in addition to AGENTS.md:

- Keep the task list current and work on one slice at a time.
- In this folder on the owner's Windows computer, do documentation work only: no installs, local database, Docker or builds. Code is built in a cloud session and tested in CI.
- Read the relevant document section before editing; take exact labels, confirmations, permissions and test IDs from `contracts/actions.json`.
- Write to the owner in Indonesian ([COMMON-STANDARD §0.2](https://github.com/yusufarst/kasir-latansa/blob/main/COMMON-STANDARD.md#02-deployment-first-overlay-2026-12-11) item 1, owner directives 2026-12-05 and 2026-12-11): progress notes before, during and after tool calls, messages between sessions, accounts and agents, task-list entries, explanations, warnings, errors, questions, checkpoints and final reports. Pass this rule to every delegated agent whose output the owner may see. Code, technical documentation, command output and logs stay in their original language.
- Execution is readiness-based (owner directive 2026-12-05): work through the slices back to back without calendar waiting, report each merged slice with the status labels SEDANG DIKERJAKAN · HAMBATAN — BUTUH TINDAKAN ANDA · CODING SELESAI — SIAP DEPLOYMENT · MENUNGGU OTORISASI DEPLOYMENT · VERIFIKASI PRODUCTION · PRODUCTION SELESAI — GO LIVE, and stop at MENUNGGU OTORISASI DEPLOYMENT. Production releases still need separate owner authorization, Kasir Latansa first.
- Status reporting (owner directive 2026-12-05): keep `docs/STATUS.md` current in Indonesian (execution status, slices, real progress, links, test evidence, issue records with ID, severity, status OPEN · INVESTIGATING · FIXING · VERIFYING · SOLVED · BLOCKED, owner actions, questions for the external second review, cost, release readiness). Update it inside the milestone's own pull request, never as report-only commits; SOLVED needs verification evidence; say whether a fact is local, pushed, merged, CI-verified or production-verified. `docs/08` §10 stays the technical log.

- Production data protection (owner directive 2026-12-05): follow AGENTS.md *Production data protection* and [docs/10](docs/10-DATA-PROTECTION.md) in every session and pass it to every delegated agent. No agent touches production data, credentials or servers; destructive commands only on disposable databases; never weaken the guards or their tests. Backup and recovery acceptance (T-DP, T-BAK) must pass before CODING SELESAI — SIAP DEPLOYMENT.

- Code graph (owner directive 2026-12-05): follow AGENTS.md *Code graph*. In a cloud session run `scripts/agent/cbm-install.sh` once, then `$HOME/.local/share/cbm/cbm cli <tool>`; no MCP registration in the repository (the owner's local user-level install would be duplicated), no hooks.

## Model routing (Router Picks Adaptive v6.0.0)

This replaces any earlier routing guidance. It never overrides AGENTS.md, the contracts, COMMON-STANDARD or an owner approval gate.

- **Lead:** `claude-opus-5-5` at `high` effort, unchanged.
  - The lead owns architecture, UX judgment, ambiguous requirements, cross-session coordination, integration and final acceptance.
  - The lead defines and checks the invariants for money, stock, document numbering, authorization, company scope and migrations.
- **Workers:** the plugin's pinned profiles, `haiku-55-{low,low-edit,medium,medium-edit,high,xhigh,max}` and `sonnet-55-{low,medium,high,xhigh,max}`.
  - Choose a profile per task by risk, ambiguity, verification cost and likely rework.
  - Use Low only for short, explicit, low-impact work.
  - Haiku never owns critical logic.
  - On failure, escalate straight to the right tier or to the lead. There is no cheap-first ladder, no silent downgrade, no older model and no extra Opus reviewer.
- **Lean use:**
  - Run deterministic checks with direct tools.
  - Never start a worker just to run a command or to show routing.
  - Prefer few, scoped workers with concise returns, and no nested agents.
  - Read targeted sections rather than whole repositories.
- **Fallback:** if a session does not expose the plugin's agents, the lead works directly or uses a verified equivalent and reports it. A profile name is not proof of the model or effort that actually ran.
- **Rp0:** no Fast mode, overages or paid usage. Never change global model, effort, billing or permission settings automatically.
