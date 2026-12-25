// All comments in English.

/** Hand-filled fields of one bulletin month; names match BulletinRecordService::FIELDS. */
export interface BulletinContent {
    year_scripture: string;
    month_scripture: string;
    reports: string;
    pray_items: string;
    sunday_date: string;
    sunday_attendence: string;
    sunday_offerings: string;
    bible_date: string;
    bible_onsite: string;
    bible_online: string;
}

export type ContentField = keyof BulletinContent;

/** GET /api/bulletin */
export interface BulletinShow {
    year: number;
    month: number;
    exists: boolean;
    content: BulletinContent;
}

/** GET /api/bulletin/auto - the blocks that come from the database, read only */
export interface BulletinAuto {
    year: number;
    month: number;
    keys: { service: string; finance: string };
    service_table: string;
    preach_table: string;
    finance_table: string;
}

export interface ApiEnvelope<T> {
    success: boolean;
    data: T;
}
