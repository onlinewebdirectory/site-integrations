import lib from './lib/node.cjs';

export const {
  VERSION,
  DEFAULT_API,
  PROOF_PATH,
  OTHER,
  FILE_NAME,
  OwdError,
  cleanHost,
  fileStore,
  createClient,
  createOwd,
  createWebHandler,
  createNodeMiddleware,
  badgeHtml,
  llmsText,
  robotsAllow,
  reportFixes,
} = lib;

export default lib;
