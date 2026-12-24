# Prompt 13

- Tool: Claude
- Date: 24 December 2026

---

Storing these variables in env isn't the better approach for a multi-tenant SaaS product. Instead, we should store them in the database per merchant with sensible default values so they can be customized per tenant based on sales agreements.
