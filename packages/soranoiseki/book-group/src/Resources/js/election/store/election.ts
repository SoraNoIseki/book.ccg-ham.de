import { defineStore } from "pinia";
import axios from "axios";
import { setupAxiosCsrf, extractErrors } from "../../shared/http";
import { buildRanking, compactName } from "../ranking";
import { say } from "../speech";
import {
    BALLOT_MARK, isBallotMark,
    type CallEntry, type Candidate, type CountSession, type Namelist, type NamelistDraft,
    type RankRow, type ResultDetail, type ResultSummary, type TabId,
} from "../types";

const FALLBACK_ERROR = "有错误发生，请稍后重试。";
const SESSION_KEY = "book.election.session";
/** A second tap on the same name within this time is taken as an accidental double tap. */
const DOUBLE_TAP_MS = 350;

let lastAdd = { index: -1, at: 0 };

/** Local date as YYYY-MM-DD, `days` from today. */
export function localDate(days = 0): string {
    const d = new Date();
    d.setDate(d.getDate() + days);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

/** Validity proposed for a new list (or an old one without a date). */
const DEFAULT_VALID_DAYS = 30;
let warningTimer: number | undefined;

export interface ElectionState {
    activeTab: TabId;
    canEditNamelists: boolean;
    namelists: Namelist[];
    isLoading: boolean;

    session: CountSession | null;
    /** Non-blocking hint after a vote, e.g. the ballot already has all its names */
    warning: string | null;

    results: ResultSummary[];
    resultsLoaded: boolean;
    openResult: ResultDetail | null;

    namelistDraft: NamelistDraft | null;
    saveSheetOpen: boolean;
    isBusy: boolean;
    errors: string[];
    successMessage: string | null;
}

function loadSession(): CountSession | null {
    try {
        const raw = localStorage.getItem(SESSION_KEY);
        const session: CountSession | null = raw ? JSON.parse(raw) : null;
        // A short-lived version wrote -2 for automatically started ballots; they are plain ballot starts.
        if (session) session.log = session.log.map((e) => (e < 0 ? BALLOT_MARK : e));
        return session;
    } catch {
        return null;
    }
}

export const useElectionStore = defineStore("election", {
    state: (): ElectionState => ({
        activeTab: "count",
        canEditNamelists: false,
        namelists: [],
        isLoading: false,
        session: loadSession(),
        warning: null,
        results: [],
        resultsLoaded: false,
        openResult: null,
        namelistDraft: null,
        saveSheetOpen: false,
        isBusy: false,
        errors: [],
        successMessage: null,
    }),

    getters: {
        votes(s): number[] {
            const votes = new Array(s.session?.candidates.length ?? 0).fill(0);
            for (const entry of s.session?.log ?? []) if (entry >= 0) votes[entry]++;
            return votes;
        },
        ballots: (s): number => (s.session?.log ?? []).filter(isBallotMark).length,
        totalVotes(): number {
            return this.votes.reduce((a, b) => a + b, 0);
        },
        expectedVotes(): number {
            return this.ballots * (this.session?.votesPerBallot ?? 0);
        },
        ranking(): RankRow[] {
            if (!this.session) return [];
            return buildRanking(this.session.candidates, this.votes, this.session.votesPerBallot);
        },
        /** Candidates already marked on the ballot being counted (only when counting ballot by ballot). */
        currentBallot(s): number[] {
            const log = s.session?.log ?? [];
            const start = log.findLastIndex(isBallotMark);
            return start < 0 ? [] : log.slice(start + 1).filter((e) => e >= 0);
        },
        /** Counted votes, newest first, with what each vote brought the candidate to. */
        recentCalls(s): CallEntry[] {
            const session = s.session;
            if (!session) return [];
            const running = new Array(session.candidates.length).fill(0);
            let ballot = 0;
            const calls: CallEntry[] = [];
            session.log.forEach((entry, pos) => {
                if (isBallotMark(entry)) {
                    ballot++;
                    return;
                }
                running[entry]++;
                const c = session.candidates[entry];
                calls.push({ pos, index: entry, code: c.code, name: c.name, votesAfter: running[entry], ballot });
            });
            return calls.reverse();
        },
    },

    actions: {
        clearMessages(): void {
            this.errors = [];
            this.successMessage = null;
        },

        async init(): Promise<void> {
            setupAxiosCsrf();
            this.isLoading = true;
            try {
                const { data } = await axios.get("/api/election/summary");
                this.canEditNamelists = data.canEditNamelists;
                this.namelists = data.namelists;
            } catch (e) {
                this.errors = await extractErrors(e, FALLBACK_ERROR);
            } finally {
                this.isLoading = false;
            }
        },

        setActiveTab(tab: TabId): void {
            this.activeTab = tab;
            this.clearMessages();
            if (tab === "results") this.loadResults();
        },

        // ---- counting ---------------------------------------------------------------------

        persist(): void {
            if (this.session) localStorage.setItem(SESSION_KEY, JSON.stringify(this.session));
            else localStorage.removeItem(SESSION_KEY);
        },

        startSession(namelist: Namelist, votesPerBallot: number): void {
            this.session = {
                namelistId: namelist.id,
                namelistTitle: namelist.title,
                candidates: namelist.candidates.map((c) => ({ ...c })),
                votesPerBallot,
                log: [],
                startedAt: new Date().toISOString(),
            };
            this.warning = null;
            this.persist();
        },

        discardSession(): void {
            this.session = null;
            this.warning = null;
            this.persist();
        },

        showWarning(text: string | null): void {
            this.warning = text;
            window.clearTimeout(warningTimer);
            if (text) warningTimer = window.setTimeout(() => (this.warning = null), 6000);
        },

        addVote(index: number): void {
            const session = this.session;
            if (!session || !session.candidates[index]) return;

            const now = Date.now();
            if (lastAdd.index === index && now - lastAdd.at < DOUBLE_TAP_MS) return;
            lastAdd = { index, at: now };

            let warning: string | null = null;
            if (!session.log.some(isBallotMark)) {
                warning = "还没有开始选票：请先点“选票张数”的 +，开始第一张。这一票已经计入。";
            } else if (this.currentBallot.length >= session.votesPerBallot) {
                warning = `本张已超过 ${session.votesPerBallot} 人。如果是忘了点 +，现在点 + 时，多出的票会算到下一张。`;
            }

            session.log.push(index);
            this.persist();
            this.showWarning(warning);
            say(compactName(session.candidates[index].name));
        },

        /**
         * Start the next ballot ("选票张数" +1). If the current ballot already has more names than
         * allowed, "+" was forgotten: the new ballot then starts right after the allowed number of
         * names, so the extra votes become the first votes of the new ballot.
         */
        nextBallot(): void {
            const session = this.session;
            if (!session) return;
            const log = session.log;
            const start = log.findLastIndex(isBallotMark);
            let pos = log.length;
            if (start >= 0 && this.currentBallot.length > session.votesPerBallot) {
                let seen = 0;
                for (let i = start + 1; i < log.length; i++) {
                    if (log[i] >= 0 && ++seen === session.votesPerBallot) {
                        pos = i + 1;
                        break;
                    }
                }
            }
            log.splice(pos, 0, BALLOT_MARK);
            this.persist();
            this.showWarning(null);
        },

        /** One ballot fewer (removes the latest ballot mark). */
        removeBallot(): void {
            const log = this.session?.log;
            if (!log) return;
            const pos = log.findLastIndex(isBallotMark);
            if (pos >= 0) log.splice(pos, 1);
            this.persist();
        },

        /** Undo the last counted name. The number of ballots is left alone (that has its own "−"). */
        undo(): void {
            const log = this.session?.log;
            if (!log) return;
            const pos = log.findLastIndex((e) => e >= 0);
            if (pos < 0) return;
            log.splice(pos, 1);
            this.persist();
            this.showWarning(null);
        },

        removeVoteAt(pos: number): void {
            const log = this.session?.log;
            if (!log || !(log[pos] >= 0)) return;
            log.splice(pos, 1);
            this.persist();
        },

        /** Quick entry: exact code (any case) or full name. Returns false when nothing matched. */
        addByInput(text: string): boolean {
            const index = this.findCandidate(text);
            if (index < 0) return false;
            this.addVote(index);
            return true;
        },

        findCandidate(text: string): number {
            const t = compactName(text).toUpperCase();
            if (!t || !this.session) return -1;
            const list = this.session.candidates;
            const byCode = list.findIndex((c) => c.code.toUpperCase() === t);
            return byCode >= 0 ? byCode : list.findIndex((c) => compactName(c.name).toUpperCase() === t);
        },

        // ---- results ----------------------------------------------------------------------

        async saveResult(title: string, heldOn: string): Promise<boolean> {
            const session = this.session;
            if (!session) return false;
            this.isBusy = true;
            this.errors = [];
            try {
                const { data } = await axios.post("/api/election/results", {
                    title, heldOn,
                    namelistId: session.namelistId,
                    namelistTitle: session.namelistTitle,
                    votesPerBallot: session.votesPerBallot,
                    candidates: session.candidates,
                    log: session.log,
                });
                this.discardSession();
                this.saveSheetOpen = false;
                this.resultsLoaded = false;
                this.setActiveTab("results");
                this.successMessage = data.message;
                await this.showResult(data.result.id);
                return true;
            } catch (e) {
                this.errors = await extractErrors(e, FALLBACK_ERROR);
                return false;
            } finally {
                this.isBusy = false;
            }
        },

        async loadResults(): Promise<void> {
            if (this.resultsLoaded) return;
            try {
                const { data } = await axios.get("/api/election/results");
                this.results = data.results;
                this.resultsLoaded = true;
            } catch (e) {
                this.errors = await extractErrors(e, FALLBACK_ERROR);
            }
        },

        async showResult(id: number): Promise<void> {
            try {
                const { data } = await axios.get(`/api/election/results/${id}`);
                this.openResult = data.result;
            } catch (e) {
                this.errors = await extractErrors(e, FALLBACK_ERROR);
            }
        },

        // ---- name lists -------------------------------------------------------------------

        editNamelist(namelist: Namelist | null): void {
            this.errors = [];
            if (namelist) {
                if (namelist.expired) return;
                this.namelistDraft = {
                    id: namelist.id,
                    title: namelist.title,
                    validUntil: namelist.validUntil ?? localDate(DEFAULT_VALID_DAYS),
                    candidates: namelist.candidates.map((c) => ({ ...c })),
                    copiedFrom: null,
                };
                return;
            }
            // A new list starts as a copy of the most recently created one (highest id).
            const latest = this.namelists.reduce<Namelist | null>((a, n) => (!a || n.id > a.id ? n : a), null);
            this.namelistDraft = { id: null, title: "", validUntil: localDate(DEFAULT_VALID_DAYS), candidates: [], copiedFrom: null };
            this.copyIntoDraft(latest?.id ?? null);
        },

        /** Replace the names of the new list with those of another list, or with 27 empty rows. */
        copyIntoDraft(namelistId: number | null): void {
            const draft = this.namelistDraft;
            if (!draft) return;
            const source = this.namelists.find((n) => n.id === namelistId) ?? null;
            draft.copiedFrom = source?.id ?? null;
            draft.candidates = source
                ? source.candidates.map((c) => ({ ...c }))
                : Array.from({ length: 27 }, (): Candidate => ({ code: "", name: "" }));
        },

        async saveNamelist(): Promise<void> {
            const draft = this.namelistDraft;
            if (!draft) return;
            this.isBusy = true;
            this.errors = [];
            const payload = {
                title: draft.title,
                validUntil: draft.validUntil,
                // Empty rows are left out rather than rejected.
                candidates: draft.candidates.filter((c) => c.code.trim() || c.name.trim()),
            };
            try {
                const { data } = draft.id
                    ? await axios.put(`/api/election/namelists/${draft.id}`, payload)
                    : await axios.post("/api/election/namelists", payload);
                this.namelists = [data.namelist, ...this.namelists.filter((n) => n.id !== data.namelist.id)];
                this.namelistDraft = null;
                this.successMessage = data.message;
            } catch (e) {
                this.errors = await extractErrors(e, FALLBACK_ERROR);
            } finally {
                this.isBusy = false;
            }
        },

        async deleteNamelist(namelist: Namelist): Promise<void> {
            this.clearMessages();
            try {
                const { data } = await axios.delete(`/api/election/namelists/${namelist.id}`);
                this.namelists = this.namelists.filter((n) => n.id !== namelist.id);
                this.successMessage = data.message;
            } catch (e) {
                this.errors = await extractErrors(e, FALLBACK_ERROR);
            }
        },
    },
});
