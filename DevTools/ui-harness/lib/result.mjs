// Common result contract for the SWUSim Playwright suites (2026-12-19).
//
// Every suite ends with ONE call:   process.exit(finish(pass, fail))     (or just `finish(pass, fail)` if it ends naturally)
//   · prints a final line  `SUMMARY pass=N fail=M`  (the run-chain.sh runner and the PHP regression runner both read it)
//   · sets process.exitCode = 1 when fail > 0, else 0, and returns that code.
// Existing per-check output and each suite's own closing line are left as they were — SUMMARY is printed AFTER them.
// A crash (uncaught exception) never reaches finish(): node exits non-zero with no SUMMARY line, which the runner reads as CRASH.
export function finish(pass, fail) {
  pass = Number(pass) || 0; fail = Number(fail) || 0;
  console.log(`SUMMARY pass=${pass} fail=${fail}`);
  const code = fail > 0 ? 1 : 0;
  process.exitCode = code;
  return code;
}
