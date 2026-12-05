/** The package version, sent to the service as `version` when the site joins. */
export declare const VERSION: string;
/** "https://onlinewebdirectory.net" */
export declare const DEFAULT_API: string;
/** "/.well-known/owd-site.txt" */
export declare const PROOF_PATH: string;
/** "(other pages)": the path further new pages are counted under, past 500 rows. */
export declare const OTHER: string;

/** An error carrying the service's own words in `message` and the HTTP status in `status` (0 when unreachable). */
export declare class OwdError extends Error {
  status: number;
  code?: 'not_connected' | 'unreachable';
  constructor(message: string, status?: number, code?: string);
}

export interface Listing {
  live: boolean;
  name: string | null;
  about: string | null;
  kind: string | null;
  contact: string | null;
  founding_number: number | null;
}

/** One thing to do next. Show `label` on the button and write no sales lines of your own. */
export interface Advice {
  key: string;
  tone: 'bad' | 'warn' | 'info';
  title: string;
  body: string;
  /** `report` or `monitor`: open a payment. `claim`: send the owner to `url`. `listing` or `badge`: that part of your own screen. */
  action: 'report' | 'monitor' | 'claim' | 'listing' | 'badge';
  label: string;
  url?: string | null;
}

/** The site as the service sees it. */
export interface Site {
  host: string;
  known: boolean;
  /** The free answer: pass, score and the date checked. null until the site has been looked at. */
  pass: boolean | null;
  score: number | null;
  checked_at: string | null;
  page: string;
  listing: Listing | null;
  badge: { html: string; seen: boolean } | null;
  paid: { monitor: boolean; monitor_until: string | null; report: boolean; verified: boolean };
  prices: { monitor_cents: number; monitor_days: number; report_cents: number; claim: string; claim_cents: number };
  /** What to show the owner first, worst first, in the service's own words. */
  advice: Advice[];
  kinds: string[];
  /** Agent name to a lower-case word found in its user agent. */
  agents: Record<string, string>;
}

export interface ConnectOffer {
  host: string;
  path: string;
  proof: string;
  secret: string;
  expires_at: string;
}

export interface ListingInput {
  /** Needed the first time only. */
  email?: string;
  name?: string;
  about?: string;
  kind?: string;
  contact?: string;
}

export interface VisitRow {
  agent: string;
  path: string;
  hits: number;
}

export interface VisitBatch {
  /** UTC day, "YYYY-MM-DD": today or one of the two days before. */
  day: string;
  /** A unique id. Send the same id again if a call may not have arrived. */
  batch: string;
  /** At most 200 rows. */
  rows: VisitRow[];
}

export interface Visits {
  week: number;
  month: number;
  since: string;
  detail: boolean;
  /** Present when the monitor is running. */
  agents?: Array<{ agent: string; hits: number }>;
  pages?: Array<{ path: string; hits: number }>;
  days?: Array<{ day: string; hits: number }>;
}

export type ReportApply = { do: 'robots_allow'; bots: string[] } | { do: 'llms_txt' };

export interface ReportLine {
  key: string;
  title: string;
  ok: boolean;
  points: number;
  max: number;
  optional?: boolean;
  found?: string | null;
  why?: string | null;
  fix?: string | null;
  sample?: string | null;
  apply?: ReportApply | null;
}

export interface Report {
  host: string;
  score: number;
  checked_at: string;
  within_reach: number;
  lines: ReportLine[];
}

/** Where the key and proof are kept when they are not in the environment. */
export interface OwdStore {
  read(maxAgeMs?: number): { key?: string; proof?: string; secret?: string; host?: string; expires_at?: string };
  /** Merges the patch. A null value removes that name. */
  write(patch: Record<string, string | null | undefined>): unknown;
}

export interface ClientOptions {
  /** The service address. Defaults to OWD_API, then https://onlinewebdirectory.net. */
  api?: string;
  /** The site key. Defaults to OWD_SITE_KEY. */
  key?: string;
  store?: OwdStore;
  /** Sent as `platform` when the site joins: "nextjs", "express" and so on. */
  platform?: string;
  fetch?: typeof fetch;
  timeoutMs?: number;
}

export interface OwdClient {
  readonly api: string;
  /** Whether a key is set. The key itself is never handed out. */
  connected(): boolean;
  onSite(listener: (site: Site) => void): void;
  call(method: 'GET' | 'POST', path: string, body?: unknown, keyed?: boolean): Promise<any>;
  /** POST /site/connect */
  connect(host: string): Promise<ConnectOffer>;
  /** POST /site/verify. The key is shown once. Do not retry in a loop. */
  verify(input: { host: string; proof: string; secret: string; platform?: string; version?: string }): Promise<{ key: string; site: Site }>;
  /** GET /site, kept for ten minutes unless `fresh`. */
  site(options?: { fresh?: boolean }): Promise<Site>;
  /** POST /site/listing */
  saveListing(fields: ListingInput): Promise<Site>;
  /** POST /site/visits */
  sendVisits(batch: VisitBatch): Promise<{ counted: number }>;
  /** GET /site/visits */
  visits(): Promise<Visits>;
  /** POST /site/orders. Send the owner's browser to `url`. */
  order(kind: 'monitor' | 'report', email: string): Promise<{ url: string }>;
  /** GET /site/report. Rejects with status 402 until the report is bought. */
  report(): Promise<Report>;
  /** POST /site/recheck. Rejects with 402 when unpaid, 429 inside ten minutes. */
  recheck(): Promise<{ score: number | null; checked_at: string | null; site: Site }>;
  /** POST /site/badge. The service looks for the badge on the home page, at most once every ten minutes. */
  badgeCheck(): Promise<{ badge: 'found' | 'missing' | 'wait'; site: Site }>;
}

export interface LlmsPage {
  title?: string;
  /** A full address, or a path when `url` is set on the list. */
  url: string;
  about?: string;
}

export interface LlmsInput {
  title?: string;
  about?: string;
  /** The site's address, for pages given as paths. */
  url?: string;
  /** The list heading. Defaults to "Main pages". */
  heading?: string;
  pages?: Array<LlmsPage | string>;
}

export interface OwdOptions extends ClientOptions {
  /** The proof to serve while joining. Defaults to OWD_SITE_PROOF. */
  proof?: string;
  /** Off by default. Serve /llms.txt from your own text, or from a list of pages. */
  llms?: { text: string } | LlmsInput;
  /** Return true for paths that should not be counted. Files such as scripts, styles and pictures are never counted. */
  skip?: (path: string) => boolean;
  /** How often counts are sent. Defaults to one hour. */
  flushMs?: number;
  /** Counts are also sent once this many rows are waiting. Defaults to 200. */
  flushRows?: number;
  /** The shortest wait between sends started by the middleware itself. Defaults to one minute. */
  retryMs?: number;
  client?: OwdClient;
  now?: () => number;
  uuid?: () => string;
}

export interface OwdRequest {
  method?: string;
  /** The path, with or without a query string. The query is dropped. */
  path: string;
  userAgent?: string | null;
}

export interface OwdResponse {
  status: number;
  headers: Record<string, string>;
  body: string;
}

export interface Owd {
  client: OwdClient;
  /** Returns a response to send, or undefined to carry on. Counts the request if an AI agent made it. Never throws. */
  handle(input: OwdRequest): OwdResponse | undefined;
  /** Sends what has been counted. Never rejects. */
  flush(): Promise<{ counted: number; waiting: number }>;
  /** Loads the list of agents now instead of on the first request. Never rejects. */
  ready(): Promise<void>;
  /** Work in flight, for hosts with waitUntil. */
  background(): Promise<unknown> | null;
  /** The agent a user agent belongs to, or ''. */
  agentFor(userAgent: string): string;
  /** How many rows are waiting to be sent. */
  waiting(): number;
  /** The badge, cut down. '' when there is none. Put it where you choose. */
  badge(): Promise<string>;
  /** Stops the hourly timer. */
  stop(): void;
}

export interface WebHandler {
  (request: Request, context?: { waitUntil?: (work: Promise<unknown>) => void } | null): Response | undefined;
  owd: Owd;
}

export declare function cleanHost(input: string): string;
export declare function createClient(options?: ClientOptions): OwdClient;
export declare function createOwd(options?: OwdOptions): Owd;
/** A Web-standard handler. This entry reads no file: the key and proof come from the environment or options. */
export declare function createWebHandler(options?: OwdOptions | Owd): WebHandler;
/** The badge cut down to one https link holding one picture. '' when there is no safe badge. */
export declare function badgeHtml(input: Site | { badge?: { html?: string } | null } | string | null | undefined): string;
/** An llms.txt made from a list of pages. */
export declare function llmsText(input?: LlmsInput): string;
/** What a paid report says this package may put right. */
export declare function reportFixes(report: Report | null | undefined): { robotsAllow: string[]; llmsTxt: boolean };
/** The robots.txt lines (User-agent: X / Allow: /) for a list of bots, or for the paid report. */
export declare function robotsAllow(input: string[] | Report): string;

declare const lib: {
  VERSION: typeof VERSION;
  DEFAULT_API: typeof DEFAULT_API;
  PROOF_PATH: typeof PROOF_PATH;
  OTHER: typeof OTHER;
  OwdError: typeof OwdError;
  cleanHost: typeof cleanHost;
  createClient: typeof createClient;
  createOwd: typeof createOwd;
  createWebHandler: typeof createWebHandler;
  badgeHtml: typeof badgeHtml;
  llmsText: typeof llmsText;
  reportFixes: typeof reportFixes;
  robotsAllow: typeof robotsAllow;
};
export default lib;
