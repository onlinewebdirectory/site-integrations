import lib from './lib/web.cjs';

export const {
  VERSION,
  DEFAULT_API,
  PROOF_PATH,
  OTHER,
  OwdError,
  cleanHost,
  createClient,
  createOwd,
  createWebHandler,
  badgeHtml,
  llmsText,
  robotsAllow,
  reportFixes,
} = lib;

export default lib;
