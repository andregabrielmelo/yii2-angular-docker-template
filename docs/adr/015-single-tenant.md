# 015. Single-tenant; tenancy as a later add-on

Status: Accepted (2026-12-26)

## Context

One of the template's sources scopes every query to the request's company. Most projects starting from the template don't need it, and tenancy touches every query, index and test.

## Decision

The template is single-tenant. `ActiveRecord::find()` (whose `ActiveQuery` already applies the soft-delete scope to every list, single item and relation) and `SearchModel` are where a tenant filter would plug in, so adding tenancy later changes those places rather than every feature.

## Consequences

- No `company_id` columns or tenant checks to carry around.
- A project that needs tenancy adds the column, the filter in `ActiveQuery::prepare()` (beside the soft-delete scope), and the user's tenant.
