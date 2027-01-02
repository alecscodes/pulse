#!/usr/bin/env node

/**
 * Standalone script to validate SPA content using Playwright (Chromium).
 * This script loads a URL, waits for JavaScript to execute, then extracts
 * title and text content for validation.
 *
 * A page decides itself how long its title and text are, so only config.maxLength characters of each are returned.
 *
 * Usage: node scripts/validate-spa-content.js <config-json>
 * Output: JSON with { title: string, textContent: string, address: string|null, error?: string }
 */

import { chromium } from 'playwright';
import { existsSync } from 'fs';

const config = JSON.parse(process.argv[2] || '{}');

(async () => {
  let browser = null;
  try {
    const chromiumPath = process.env.CHROMIUM_PATH || (process.platform === 'linux' ? '/usr/bin/chromium' : null);
    
    const launchOptions = {
      headless: true,
      args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage'],
    };
    
    if (chromiumPath && existsSync(chromiumPath)) {
      launchOptions.executablePath = chromiumPath;
    }
    
    browser = await chromium.launch(launchOptions);
    const page = await browser.newPage();
    await page.setViewportSize({ width: 1280, height: 720 });
    // Where the page finally shown came from, after every redirect.
    let lastNavigation = null;
    page.on('response', (response) => {
      if (response.request().isNavigationRequest() && response.frame() === page.mainFrame()) {
        lastNavigation = response;
      }
    });
    await page.goto(config.url, {
      waitUntil: 'networkidle',
      timeout: 30000,
    });

    const rawTitle = ((await page.title()) || '').slice(0, config.maxLength);
    const result = {
      title: rawTitle.replace(/\s+/g, ' ').trim(),
      textContent: ((await page.evaluate(() => document.body.textContent || '')) || '').slice(0, config.maxLength),
      address: (await lastNavigation?.serverAddr())?.ipAddress.replace(/^\[|\]$/g, '') ?? null,
    };

    console.log(JSON.stringify(result));
  } catch (error) {
    console.log(JSON.stringify({
      title: '',
      textContent: '',
      error: (error.message || String(error)).slice(0, config.maxLength),
    }));
    process.exit(1);
  } finally {
    if (browser) {
      await browser.close().catch(() => {});
    }
  }
})();

