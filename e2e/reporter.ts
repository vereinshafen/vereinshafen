import type { Reporter, TestCase, TestResult } from '@playwright/test/reporter';

/** Logs the start and the end of every test with its duration. */
export default class StartEndReporter implements Reporter {
  onTestBegin(test: TestCase): void {
    console.log(`START ${test.titlePath().slice(1).join(' > ')}`);
  }

  onTestEnd(test: TestCase, result: TestResult): void {
    console.log(`END   ${test.titlePath().slice(1).join(' > ')} ${result.status} ${result.duration} ms`);
  }
}
