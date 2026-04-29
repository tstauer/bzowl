# AI Agent Guidelines for BZOWL

Welcome! This repository uses a highly granular, agent-friendly documentation structure to support **Autonomous Agentic AI** (2026 best practices).

**⚠️ CRITICAL RULE:** Do NOT modify the legacy code in the `web/` folder unless explicitly instructed. All new development takes place in the modern Symfony implementation (`src/`).

---

## 📚 Agent Manifest & Documentation Index

To prevent context pollution and token waste, do **not** scan the entire repository blindly. Read **only** the documentation files relevant to your current task.

### 🏛️ Architecture & Guidelines
*   [Architecture & Tech Stack (`docs/architecture/principles.md`)](docs/architecture/principles.md): Framework versions, DDD, Hexagonal Architecture (Ports and Adapters), and folder isolation rules.
*   [Security & Auth (`docs/architecture/security.md`)](docs/architecture/security.md): User roles, voters, permissions.
*   [Workflow & Development (`docs/workflow/development.md`)](docs/workflow/development.md): Testing rules (`make run-tests`), Docker commands, and Frontend constraints.
*   [Agentic Guardrails (`docs/workflow/agent-guardrails.md`)](docs/workflow/agent-guardrails.md): ⚠️ CRITICAL: Strict safety, scope, and operational boundaries for AI agents.

### 🧩 Domain Contexts
*   [Users & Teams (`docs/domain/users_and_teams.md`)](docs/domain/users_and_teams.md)
*   [Matches & Servers (`docs/domain/matches_and_servers.md`)](docs/domain/matches_and_servers.md)
*   [Messaging & CMS (`docs/domain/messaging_and_cms.md`)](docs/domain/messaging_and_cms.md)

---

## 🤖 General Agent Instructions

1.  **Gather Context Autonomously:** Use specialized search tools to read the specific `docs/` file relevant to your task *before* making architectural decisions.
2.  **Isolate External Dependencies:** Core code uses the standard Symfony structure, but external dependencies (like BZFlag game integration) MUST reside in their own folder (e.g., `src/Integration/BZFlag/`).
3.  **Proactive Testing:** Run `make run-tests` and fix failures autonomously. Never submit broken builds.
4.  **Match the Style:** Follow the existing codebase style (indentation, naming, strict typing `declare(strict_types=1);`).
5.  **Propose Options:** For significant architectural deviations, propose 2-3 approaches to the user before writing code.
