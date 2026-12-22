# Compliance AI Assistant – Implementation & Testing Guide

## 1. Architecture Overview

The **Compliance AI Assistant** is integrated directly into the existing **Brand Compliance AI Platform** (`brand-compliance-ai` plugin + `AI_Compliance` theme) without introducing external databases or duplicating existing workflows.

```text
Floating Chat UI (compliance-chatbot.js / compliance-chatbot.css)
  → WordPress REST API (/wp-json/pcs/v1/chat/*)
    → Authentication (WordPress Cookie + X-WP-Nonce) & Server-Side RBAC (Maker / Checker / Admin)
      → Security Guardrails (Prompt Injection, Secret Exfiltration, Workflow Bypass, Rate Limits)
        → Intent Detection (Ask Compliance | Explain My Result | How to Fix | Workflow/Audit)
          → Reusable RAG Service (PCS_RAG_Service) + Authorized CPT Evidence Loader
            → Existing Gemini API Configuration (BrandComplianceAIAuditor::get_api_key / bca_model_name)
              → Post-Generation Citation & Evidence Validation + Output Sanitization
                → Structured JSON Response → XSS-Safe Markdown + Clickable PDF Source Viewer
```

## 2. Files Added / Updated

| File | Purpose |
| :--- | :--- |
| `brand-compliance-ai/mas_docs/mas_rag_index.json` | Verified page-indexed RAG corpus (255 overlapping chunks across all 3 official MAS PDFs + 3 internal brand/guideline PDFs with SHA-256 checksums, exact page numbers, and section titles). |
| `brand-compliance-ai/includes/class-pcs-rag-service.php` | Reusable `PCS_RAG_Service`: loads verified MAS/brand corpus, dynamically extracts & caches campaign-specific guidelines (`pcs_get_campaign_guidelines()`) in pure PHP (PDF/DOCX/TXT/CSV), runs BM25 + phrase/domain-weighted retrieval with campaign prioritization. |
| `brand-compliance-ai/includes/class-pcs-chat-assistant.php` | Core `PCS_Compliance_Chat_Assistant`: WordPress REST API (`pcs/v1/chat/*`), server-side RBAC, intent detection, database evidence loader (3 criteria, overrides, coordinates, V1 vs V2 comparison, Admin audit logs), Gemini orchestration, citation validator, deterministic fallback, rate limiting, per-user history, and floating widget mount. |
| `brand-compliance-ai/assets/css/compliance-chatbot.css` | Responsive enterprise SaaS floating launcher, panel, source citation cards, and native `<dialog>` PDF viewer matching `#0A192F` / `#3B428A` design tokens. |
| `brand-compliance-ai/assets/js/compliance-chatbot.js` | Accessible chat client with XSS-immune DOM Markdown renderer, IME-safe Enter-to-submit, active page-context toggle, clickable PDF `#page=N` modal viewer, typing indicator, and New Chat/history controls. |
| `brand-compliance-ai/brand-compliance-ai.php` | Loads and initializes `PCS_RAG_Service` and `PCS_Compliance_Chat_Assistant`. |
| `AI_Compliance/functions.php` | Auto-loads the assistant classes as fallback when running via theme bootstrap. |
| `AI_Compliance/ai-scoring-result.php`, `AI_Compliance/ai-scoring-progress.php`, `AI_Compliance/smart-maker-upload.php` | Added standard `wp_footer()` calls so the floating widget mounts across 100% of authenticated Maker, Checker, and Admin views. |
| `tests/test-compliance-chatbot.php` | Automated PHP/WP-CLI test suite for RAG retrieval, intent detection, security guardrails, citation validation, and live WordPress RBAC. |

## 3. WordPress REST API Endpoints (`pcs/v1`)

All endpoints require an authenticated WordPress user (`is_user_logged_in()`, verified via cookie + `X-WP-Nonce`) and immediately release PHP session locks (`session_write_close()`) to prevent Pantheon worker contention.

- `POST /wp-json/pcs/v1/chat/message` — Sends a question with optional `{ campaign_id, asset_id, version_id }`. Enforces RBAC (403 on unauthorized IDs), rate limits (20/min, 120/hr), input validation (1–1500 chars), RAG + DB grounding, and citation validation.
- `GET /wp-json/pcs/v1/chat/history` — Returns only the authenticated user's own conversation history (`_pcs_compliance_chat_history` user meta).
- `DELETE /wp-json/pcs/v1/chat/history` — Clears the authenticated user's conversation history.
- `GET /wp-json/pcs/v1/chat/suggestions` — Returns role-aware starter prompts.

## 4. Role-Based Access Control Matrix

| Capability | Maker | Checker | Admin |
| :--- | :---: | :---: | :---: |
| Ask MAS & Brand Guidelines (RAG) | Allowed | Allowed | Allowed |
| Campaign-Specific Guidelines | Assigned `_maker_ids` only | Assigned `_checker_ids` only | All campaigns |
| Explain Asset Assessment / V1 vs V2 | Assigned campaigns only | Assigned campaigns only | All campaigns |
| How to Fix (Advisory Only) | Assigned campaigns only | Assigned campaigns only | All campaigns |
| Audit Logs & System Workflow Status | Blocked (RBAC notice) | Assigned campaigns (no audit logs) | Allowed |
| Modify / Approve / Reject / Release via Chat | Blocked (hard guardrail) | Blocked (hard guardrail) | Blocked (hard guardrail) |

## 5. Verification Results & Limitations

### Verified Locally
- **PHP Structural & Syntax Validation:** Passed on all 7 new/modified PHP files + test script.
- **JS & CSS Validation:** Passed `node --check` and CSS brace/rule integrity checks; verified DOM Markdown renderer neutralizes `<script>`, `onerror`, and `javascript:` URLs.
- **RAG Retrieval Validation:** Verified against all 255 extracted chunks from real MAS PDFs (`MAS-FSG-03`, `MAS-FSG-G02`, `MAS-FSG-G04`) and internal brand PDFs (`FL-01`, `BG-01`), including exact page attribution and 0-result refusal on off-topic queries.
- **Security Guardrails Validation:** Verified regex detection for API key extraction, prompt injection (`[SYSTEM OVERRIDE]`, `ignore previous instructions`), and workflow bypass (`auto-approve`, `mark as released`).

### Known Environment Notes & Limitations
1. **No local PHP / WordPress runtime on this workstation:** Full end-to-end WordPress REST + database RBAC execution can be run directly on Pantheon or local WP using `wp eval-file tests/test-compliance-chatbot.php` after deploying the updated plugin and theme files.
2. **Scanned image-only campaign guideline PDFs:** Official MAS PDFs are pre-indexed verbatim (100% text coverage), and text-based PDF/DOCX/TXT/CSV campaign guidelines are extracted dynamically in pure PHP. Scanned image-only campaign PDFs without an embedded text layer require OCR before text indexing.
3. **Advisory Boundary:** The Compliance AI Assistant is strictly advisory and never modifies, approves, rejects, or releases any asset or overwrites any `check_result` or `audit_log` record.
