import fs from 'fs';
import path from 'path';
import { execSync } from 'child_process';

const distDir = './dist';
const assetsDir = path.join(distDir, 'assets');

// 1. Find the main JS file from index.html
let html = fs.readFileSync(path.join(distDir, 'index.html'), 'utf8');
const jsMatch = html.match(/src="\/assets\/(index-[^"]+\.js)"/);

if (!jsMatch) {
  console.error('Could not find main JS file in index.html');
  process.exit(1);
}

const jsFileName = jsMatch[1];
const jsPath = path.join(assetsDir, jsFileName);
const legacyJsFileName = 'bundle-tv.js';
const legacyJsPath = path.join(assetsDir, legacyJsFileName);

console.log(`Transforming ${jsFileName} to legacy IIFE format...`);

// 2. Use esbuild to convert to IIFE
try {
  execSync(`./node_modules/.bin/esbuild ${jsPath} --format=iife --target=es2015 --outfile=${legacyJsPath}`, { stdio: 'inherit' });
} catch (err) {
  console.error('esbuild failed:', err);
  process.exit(1);
}

// 3. Update index.html
console.log('Updating index.html...');
let updatedHtml = html
  .replace(/type="module" /g, 'defer ')
  .replace(/crossorigin /g, '')
  .replace(/src="\/assets\/index-[^"]+\.js"/, `src="/assets/${legacyJsFileName}"`);

// Also fix the CSS link just in case
updatedHtml = updatedHtml.replace(/crossorigin href="/g, 'href="');

fs.writeFileSync(path.join(distDir, 'index.html'), updatedHtml);

console.log('Done! Dist folder is now TV-compatible (nomodule).');
