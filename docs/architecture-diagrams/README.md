# Architecture Diagrams

Mermaid diagrams for the Phase 2 architecture. They render on GitHub/GitLab and in VS Code with a Mermaid preview extension.

| File | Shows |
|---|---|
| [01-module-dependencies.md](01-module-dependencies.md) | Modules by layer and the allowed direction of dependencies |
| [02-request-flow.md](02-request-flow.md) | How a request passes through controller, form request, policy, service, actions, events |
| [03-place-online-order-sequence.md](03-place-online-order-sequence.md) | The online checkout transaction across modules |
| [04-pos-checkout-sequence.md](04-pos-checkout-sequence.md) | The POS checkout transaction, including payments and debt |
| [05-payment-callback-sequence.md](05-payment-callback-sequence.md) | Idempotent processing of a gateway callback |
| [06-events-and-jobs.md](06-events-and-jobs.md) | Domain events, their listeners, and scheduled jobs |
| [07-deployment.md](07-deployment.md) | Runtime processes and external systems |
| [08-stock-conversion-sequence.md](08-stock-conversion-sequence.md) | Explicit conversion of stock between units, and its reversal |

Database diagrams are in [../database-erd.md](../database-erd.md). Business workflow diagrams are in [../business-workflows.md](../business-workflows.md).
