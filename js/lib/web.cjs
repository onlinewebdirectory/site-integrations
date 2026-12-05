'use strict';

/**
 * The entry for edge and worker runtimes: no disk, no Node modules.
 * The key and proof come from the environment or from options.
 */

const core = require('./core.cjs');

module.exports = {
  VERSION: core.VERSION,
  DEFAULT_API: core.DEFAULT_API,
  PROOF_PATH: core.PROOF_PATH,
  OTHER: core.OTHER,
  OwdError: core.OwdError,
  cleanHost: core.cleanHost,
  createClient: core.createClient,
  createOwd: core.createOwd,
  createWebHandler: (options) => core.createWebHandler(options),
  badgeHtml: core.badgeHtml,
  llmsText: core.llmsText,
  robotsAllow: core.robotsAllow,
  reportFixes: core.reportFixes,
};
