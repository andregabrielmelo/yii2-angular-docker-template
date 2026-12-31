/** The `_meta` of a page of a list endpoint (`{items, _links, _meta}`). */
export interface PageMeta {
  totalCount: number;
  pageCount: number;
  /** From 1. */
  currentPage: number;
  perPage: number;
}

/** A page of a list endpoint. */
export interface Page<T> {
  items: T[];
  _meta: PageMeta;
}
