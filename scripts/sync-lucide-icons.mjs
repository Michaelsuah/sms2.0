// Copies the Lucide icons the application uses from the pinned lucide-static package into resources/icons/lucide
// (Prompt 09, D-64: one icon library). Icons are inlined server-side by <x-alt.icon>, so they cost no JavaScript and
// work without the build (error pages). Add a name to ICONS and run `make icons`; the copied files are committed.
// Lucide is ISC-licensed; its licence is copied next to the icons.
import { copyFileSync, existsSync, mkdirSync, readdirSync, rmSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const source = join(root, 'node_modules', 'lucide-static');
const target = join(root, 'resources', 'icons', 'lucide');

export const ICONS = [
    'archive', 'arrow-down', 'arrow-left', 'arrow-right', 'arrow-up', 'arrow-up-down', 'banknote', 'bell',
    'book-open', 'building-2', 'calendar', 'calendar-check', 'calendar-days', 'chart-column', 'check', 'chevron-down',
    'chevron-left', 'chevron-right', 'chevrons-left', 'chevrons-right', 'circle', 'circle-alert', 'circle-check',
    'circle-dot', 'circle-help', 'circle-x', 'clipboard-list', 'clock', 'copy', 'download', 'eye', 'file-check',
    'file-pen-line', 'file-text', 'filter', 'folder', 'graduation-cap', 'hash', 'history', 'house', 'inbox', 'info',
    'key-round', 'landmark', 'layers', 'layout-dashboard', 'list-checks', 'loader-circle', 'locate-fixed', 'lock',
    'log-out', 'mail', 'map', 'map-pin', 'map-pin-check', 'map-pinned', 'menu', 'message-square-text',
    'monitor-smartphone', 'pencil', 'play', 'plus', 'printer', 'refresh-cw', 'repeat', 'rotate-ccw', 'save', 'school',
    'scroll-text', 'search', 'send', 'settings', 'shield', 'shield-check', 'toggle-right', 'trash-2',
    'triangle-alert', 'undo-2', 'upload', 'user', 'user-plus', 'user-round', 'users', 'wallet', 'x',
];

if (!existsSync(join(source, 'icons'))) {
    console.error('lucide-static is not installed: run `make npm cmd=ci` first.');
    process.exit(1);
}

const missing = ICONS.filter((name) => !existsSync(join(source, 'icons', `${name}.svg`)));
if (missing.length > 0) {
    console.error(`Unknown Lucide icon(s): ${missing.join(', ')}`);
    process.exit(1);
}

mkdirSync(target, { recursive: true });
for (const file of readdirSync(target)) {
    if (file.endsWith('.svg')) rmSync(join(target, file));
}
for (const name of ICONS) {
    copyFileSync(join(source, 'icons', `${name}.svg`), join(target, `${name}.svg`));
}
copyFileSync(join(source, 'LICENSE'), join(target, 'LICENSE'));
console.log(`Copied ${ICONS.length} Lucide icons to resources/icons/lucide.`);
