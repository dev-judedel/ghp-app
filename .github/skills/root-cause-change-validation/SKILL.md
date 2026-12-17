---
name: root-cause-change-validation
description: "Use when implementing or debugging a code change and you need a disciplined workflow: locate the behavior owner, form a falsifiable hypothesis, make the smallest edit, run focused validation, and iterate without widening scope unnecessarily."
argument-hint: "Describe the requested behavior, failing check, or code anchor."
user-invocable: true
disable-model-invocation: false
---

# Root-Cause Change Validation

Use this skill for focused implementation and debugging work in an existing repository. The goal is a verified behavioral change with minimal unrelated churn.

## Workflow

1. **Anchor the investigation.** Start from the most concrete available signal: a named file, symbol, failing test, error, command, or nearby implementation. If none is provided, perform one targeted search to find it.
2. **Read locally.** Inspect only the owning abstraction, the nearest code that computes or mutates the behavior, and one nearby test or call site when available. If the initial file only wires or forwards values, follow one hop to the code that decides the behavior.
3. **State a hypothesis.** Before editing, write down one falsifiable explanation for the current behavior and one cheap check that could disconfirm it. Stop exploring once both are clear.
4. **Choose the smallest probe.** Make the smallest reversible edit that tests the hypothesis. Preserve existing APIs, local conventions, and unrelated user changes. Avoid speculative refactors.
5. **Validate immediately.** After the first substantive edit, run the narrowest executable check available, in this order:
   - the failing behavior or focused test
   - a narrow test for the touched slice
   - a targeted compile, typecheck, or lint command
   - a diff inspection only when no executable check is available
6. **Interpret the result.**
   - If validation succeeds, make only adjacent follow-up edits required by the same behavior and rerun the focused check.
   - If it fails but supports the hypothesis, repair the same slice and rerun the same check.
   - If it falsifies the hypothesis, follow one nearby hop to the more direct behavior owner, revise the hypothesis, and choose a new small probe.
   - If it is ambiguous, read one nearby dependency, test, or call site, then decide between local repair and the one-hop follow-up.
7. **Broaden only deliberately.** Expand validation when the change crosses module boundaries, changes a shared contract, or affects a user-facing workflow. Do not reopen broad exploration after a local result unless the local paths are exhausted.
8. **Finish with evidence.** Confirm the focused validation passed, report any broader tests not run, and summarize the files and behavior changed. Mention unrelated pre-existing failures without attempting to fix them.

## Guardrails

- Do not revert dirty-worktree changes that were not made for this task.
- Do not commit or create branches unless explicitly requested.
- Keep edits scoped and ASCII by default; preserve the repository's style.
- Prefer existing helpers, libraries, test patterns, and commands over new abstractions.
- Do not add comments unless they explain genuinely non-obvious logic.
- If no safe, discriminating check exists, ask for clarification before making a broad change.

## Completion Checklist

- [ ] The behavior owner and local code path are identified.
- [ ] A falsifiable hypothesis and disconfirming check were established before editing.
- [ ] The smallest plausible change was made.
- [ ] Focused executable validation was run after editing.
- [ ] Failures were interpreted and repaired within the same slice, or clearly reported.
- [ ] No unrelated changes were reverted or introduced.
- [ ] The final result states what changed and what was validated.
