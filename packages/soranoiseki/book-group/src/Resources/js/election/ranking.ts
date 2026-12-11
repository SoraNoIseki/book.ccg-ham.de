import type { Candidate, RankRow } from "./types";

/**
 * Rank like Excel's RANK.EQ: equal votes share a rank and the next rank is skipped.
 * Everybody placed within the number of seats is elected (ties at the edge included),
 * but only with at least one vote.
 */
export function buildRanking(candidates: Candidate[], votes: number[], seats: number): RankRow[] {
    const rows: RankRow[] = candidates.map((c, index) => ({
        index, code: c.code, name: c.name, votes: votes[index] ?? 0, rank: 0, tied: false, elected: false,
    }));

    const sorted = [...rows].sort((a, b) => b.votes - a.votes || a.index - b.index);
    sorted.forEach((row, i) => {
        row.rank = i > 0 && sorted[i - 1].votes === row.votes ? sorted[i - 1].rank : i + 1;
    });

    const count = new Map<number, number>();
    for (const r of rows) count.set(r.votes, (count.get(r.votes) ?? 0) + 1);
    for (const r of rows) {
        r.tied = r.votes > 0 && (count.get(r.votes) ?? 0) > 1;
        r.elected = r.votes > 0 && r.rank <= seats;
    }

    return sorted;
}

/** Names are typed with a space between two characters for alignment ("王 榛"); speech and search ignore it. */
export function compactName(name: string): string {
    return name.replace(/\s+/g, "");
}
