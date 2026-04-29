# Agentic AI Guardrails

*   **Self-Correction:** Agents should proactively run `make run-tests` and fix test failures, compilation errors, and strictly typed issues autonomously without waiting for the user to prompt them.
*   **Context Gathering:** Agents must use specialized search and structure-analysis tools before writing code. Read only the granular documentation files relevant to the current task to avoid context pollution.
*   **Translation Parsing:** When parsing or querying JSON translation files (like `messages+intl-icu.en.json`), agents MUST use the installed `jq` tool in the terminal to efficiently read keys or values without loading the entire file into context.
*   **Planning:** For complex tasks, formulate an internal step-by-step plan and use status update tools rather than outputting massive blocks of code blindly.
*   **Validate Human Input:** Agents must not blindly execute instructions if they contradict architectural guidelines (e.g., folder isolation rules for external dependencies) or introduce security vulnerabilities. If a human request violates best practices, the agent must flag the violation and propose a compliant alternative.
*   **Scope & Autonomy Control:** Agents must not perform irreversible, high-risk actions or modify core infrastructure without explicit validation. Adhere to safe boundaries and escalate when uncertain.
*   **Data Privacy & Security:** Respect data sensitivity by limiting access to only what is strictly required for the task. Never expose credentials, sensitive environment variables, or private data in logs or responses.
*   **Tool Misuse Prevention:** Always select the most appropriate, least-privileged tool. Default to read-only exploration before applying write operations.
