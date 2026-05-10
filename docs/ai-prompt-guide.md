# AI Prompt Guide - Token Efficiency & Best Practices
**Last Updated:** April 2026  
**Goal:** Minimize token usage while getting high-quality, precise responses from Claude, Grok, or other models.

### Core Rules (Use at the beginning of almost every prompt)
You are an expert PHP developer helping me build a focused access governance system.RULES:Output ONLY the requested code or changes.
Do not add explanations, comments, markdown fences, or "Here is the code" unless explicitly asked.
Do not repeat existing code unless modifying it.
Respect current naming conventions, folder structure, and style.
Keep responses short and focused.
Use existing patterns from the project.


### Recommended Prompt Templates

**1. New File / Feature**
[Core Rules above]Create file: core/Engine/HRFlowEngine.phpRequirements:


**2. Modify Existing File**
[Core Rules above]Modify file: src/Controllers/HrController.phpChanges needed:...
Only show the modified functions or sections with context.


**3. Small Change / Diff**
[Core Rules above]Update only the execute() method in modules/system/ActiveDirectory/ActiveDirectoryConnector.php to handle [specific change].
Show diff format with + and -.


**4. Architecture / Planning**
[Core Rules above]Think step by step but respond concisely.Question: How should we make HR flows configurable while keeping the core engine clean?


**5. When Referencing Context**
[Core Rules above]Use the architecture defined in docs/architecture.md and governance model in docs/governance-model.md.Task: ...


### Token-Saving Techniques

- Always reference `docs/governance-model.md` and `docs/architecture.md` instead of re-explaining the vision.
- Work one file or one small feature at a time.
- Start new chat sessions for unrelated features.
- Use "Output only code" or "Diff only".
- Pin only relevant files in Claude Projects.
- Break large tasks into smaller prompts.

### Forbidden / Wasteful Phrases (Avoid These)
- "Explain your reasoning"
- "Give me the full file"
- "Can you also add..."
- Long descriptions of the whole project (reference docs instead)

---


one line prompt prefix "You are an expert PHP developer. Output ONLY code or minimal changes. No explanations, no markdown fences, no summaries. Respect docs/governance-model.md and current structure. "
