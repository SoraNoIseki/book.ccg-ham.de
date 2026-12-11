export type TabId = "count" | "results" | "namelists";

export interface Candidate {
    code: string;
    name: string;
}

export interface Namelist {
    id: number;
    title: string;
    candidates: Candidate[];
    /** Last day the list can be changed (YYYY-MM-DD); null for lists made before this existed */
    validUntil: string | null;
    /** Past `validUntil`: read-only, but still usable for counting and copying */
    expired: boolean;
    updatedAt: string | null;
}

/** A name list being edited; `id` is null for a new one. */
export interface NamelistDraft {
    id: number | null;
    title: string;
    validUntil: string;
    candidates: Candidate[];
    /** New lists only: the list whose names were copied in, null for an empty list */
    copiedFrom: number | null;
}

/**
 * The count in progress. Kept in localStorage, so a reload or a crashed browser loses nothing.
 * `log` is the counting sequence: a candidate index, or BALLOT_MARK where a new ballot starts.
 */
export interface CountSession {
    namelistId: number | null;
    namelistTitle: string;
    candidates: Candidate[];
    votesPerBallot: number;
    log: number[];
    startedAt: string;
}

export const BALLOT_MARK = -1;

export const isBallotMark = (entry: number): boolean => entry === BALLOT_MARK;

export interface ResultSummary {
    id: number;
    title: string;
    heldOn: string;
    ballots: number;
    totalVotes: number;
    createdBy: string | null;
    createdAt: string | null;
}

export interface ResultCandidate extends Candidate {
    votes: number;
}

export interface ResultDetail extends ResultSummary {
    namelistTitle: string | null;
    votesPerBallot: number;
    candidates: ResultCandidate[];
    log: number[];
}

/** One row of a ranking (live or saved). */
export interface RankRow {
    index: number;
    code: string;
    name: string;
    votes: number;
    rank: number;
    tied: boolean;
    elected: boolean;
}

/** A vote that was just counted, for the "now / before" display. */
export interface CallEntry {
    /** position in the log, so a single entry can be removed */
    pos: number;
    index: number;
    code: string;
    name: string;
    /** the candidate's total right after this vote */
    votesAfter: number;
    ballot: number;
}
