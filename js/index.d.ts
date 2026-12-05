export * from './web.js';
import type { Owd, OwdClient, OwdOptions, OwdStore, WebHandler } from './web.js';

/** The name of the local file: ".owd-site.json". */
export declare const FILE_NAME: string;

export interface NodeOptions extends OwdOptions {
  /**
   * Where the local file is. Defaults to .owd-site.json in the working folder.
   * Pass false to read the environment and options only.
   */
  file?: string | false;
}

export interface FileStore extends OwdStore {
  /** The full path of the file. */
  file: string;
}

/** The local file. Written with mode 0600. Keep it out of git. */
export declare function fileStore(file?: string): FileStore;

/** The service client. Key from OWD_SITE_KEY, else from .owd-site.json. */
export declare function createClient(options?: NodeOptions): OwdClient;

/** The middleware core. Key and proof from the environment, else from .owd-site.json. */
export declare function createOwd(options?: NodeOptions): Owd;

/** A Web-standard handler, with .owd-site.json as a fallback for the key and proof. */
export declare function createWebHandler(options?: NodeOptions | Owd): WebHandler;

export interface NodeRequestLike {
  method?: string;
  url?: string;
  originalUrl?: string;
  headers: Record<string, string | string[] | undefined>;
}

export interface NodeResponseLike {
  statusCode: number;
  setHeader(name: string, value: string): unknown;
  end(body?: string): unknown;
}

export interface NodeMiddleware {
  /** Returns true when it answered the request itself. Calls next() otherwise, when given. */
  (req: NodeRequestLike, res: NodeResponseLike, next?: (error?: unknown) => void): boolean;
  owd: Owd;
}

/** For Node http, Express and Connect. */
export declare function createNodeMiddleware(options?: NodeOptions | Owd): NodeMiddleware;

declare const lib: {
  FILE_NAME: typeof FILE_NAME;
  fileStore: typeof fileStore;
  createClient: typeof createClient;
  createOwd: typeof createOwd;
  createWebHandler: typeof createWebHandler;
  createNodeMiddleware: typeof createNodeMiddleware;
} & Omit<typeof import('./web.js').default, 'createClient' | 'createOwd' | 'createWebHandler'>;
export default lib;
