const PERIODS = ['winter', 'spring', 'summer', 'fall'];

/**
 * The page of the season before the running one. Seasons are the quarters of a
 * year, in UTC. In the demo history that season has its matches; the running
 * one has none on its first days, so its page shows no table.
 */
export function previousSeason(now = new Date()): string {
    const quarter = Math.floor(now.getUTCMonth() / 3);
    return quarter === 0 ? `/seasons/fall-${now.getUTCFullYear() - 1}` : `/seasons/${PERIODS[quarter - 1]}-${now.getUTCFullYear()}`;
}
