# 008. Single-tenant; tenancy as a later add-on

Status: Accepted (2026-12-14)

## Context

seonsfenix scopes every query to the request's company. Most projects starting from this template don't need it, and tenancy touches every query, index and test.

## Decision

The template is single-tenant. `ActiveController`'s `scope()` hook and `SearchModel` are where a tenant filter would plug in, so adding tenancy later changes those two places rather than every feature.

## Consequences

- No `company_id` columns or tenant checks to carry around.
- A project that needs tenancy adds the column, the filter in the hook, and the user's tenant; PLAN.md lists it among the add-ons.
