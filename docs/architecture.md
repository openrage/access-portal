# System Architecture Overview

## Design Principles
- Single core codebase
- Everything possible lives in modules (99% of new work)
- HRIS is upstream source of truth
- Configurable > Hardcoded
- Auditability and traceability first

## Folder Structure (Target)
- `core/` → Engine, Registry, HRFlowEngine (protected)
- `modules/` → All extensions (system, hr, report, feature, output)
- `config/flows/` → Declarative HR flow definitions
- `src/` → Web layer (Controllers, Repositories, etc.) — keep thin

## Future Vision
- Configurable HR flows (YAML + eventual visual designer)
- Strong modular system
- Focused on governance value, not HR breadth