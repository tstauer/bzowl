/**
 * A day of next January at noon, as the match form takes it, for a match a
 * spec stores and deletes again.
 *
 * It lies ahead, so the match is the newest in the rating chain and no rating
 * is replayed while parallel specs run. And it lies in another year, so the
 * match is in no season a parallel spec looks at; tomorrow could be.
 */
export function nextJanuary(day: number): string {
  return `${new Date().getUTCFullYear() + 1}-01-${String(day).padStart(2, '0')}T12:00`;
}
