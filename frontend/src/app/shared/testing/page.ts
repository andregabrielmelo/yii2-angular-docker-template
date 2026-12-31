import type { Page } from '../types/page';

/** One page holding every item, as the API's lists return it. */
export function aPage<T>(items: T[]): Page<T> {
  return {
    items,
    _meta: { totalCount: items.length, pageCount: 1, currentPage: 1, perPage: 10 },
  };
}
