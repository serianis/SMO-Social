# SMO-Social Feature Architecture & Prioritization

This document outlines the architecture, priority, cost, and risk of new enterprise-grade social media features designed for the SMO-Social WordPress plugin.

## Feature Matrix

| Feature | Priority | Implementation Cost | Risk / Complexity | Description |
| :--- | :--- | :--- | :--- | :--- |
| **Per-Platform Validation** | High | Low | Low | Real-time validation for character limits, media aspect ratios, and payload sizes per platform (X, LinkedIn, FB). Prevents API rejections. |
| **Hashtag & UTM Builder** | High | Low | Low | Automated generation and appending of campaign UTM tags and context-aware hashtags. Enhances analytics tracking. |
| **Token Expiry Monitoring** | High | Medium | Medium | Background cron job to check OAuth token health and send alerts before expiration. Prevents silent posting failures. |
| **Failure Alerts & Webhooks** | High | Medium | Medium | System to catch API failures and notify admins via email or webhooks (e.g., Slack/Discord). |
| **Audit Log** | Medium | Medium | Low | Immutable log of who scheduled what, when it was approved, and publishing outcomes. |
| **Link Health Check** | Medium | Medium | Low | Pre-flight HEAD requests to ensure links are not 404, returning redirects properly, and have valid OpenGraph tags. |
| **Alt-Text Check (A11y)** | Medium | Low | Low | Enforces accessibility by warning or blocking publishing of media without valid alt-text. |
| **A/B Variants** | Medium | High | High | Ability to schedule multiple variations of a post and track which performs best. Requires complex DB schema changes. |
| **Evergreen Recycling** | Low | High | High | Automatically requeue successful past content during empty schedule slots. High risk of spamming if misconfigured. |
| **Best-Time-To-Post** | Low | High | High | ML/Analytics driven optimal scheduling. Requires historical data aggregation and complex timezone handling. |
| **Approval Reminders** | Low | Medium | Low | Email reminders for editors to approve drafts. |

## Implementation Strategy (Greenfield)
To maintain feature parity while ensuring maintainability, we use an Interface-driven approach. 
1. `includes/Contracts/` - Contains all interfaces (e.g., `SocialValidatorInterface`, `LinkHealthInterface`).
2. `tests/` - Mocks and offline unit tests to verify business logic without hitting live APIs.
