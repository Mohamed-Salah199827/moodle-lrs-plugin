import {readFileSync, writeFileSync, mkdirSync} from 'node:fs';

const source = new URL('../amd/src/video.js', import.meta.url);
const directory = new URL('../amd/build/', import.meta.url);
const output = new URL('video.min.js', directory);
const sourceCode = readFileSync(source, 'utf8').replaceAll('\r\n', '\n').trimEnd();
const exportLine = 'export const init = ';
if (sourceCode.split(exportLine).length !== 2) {
    throw new Error('The video module must export init once.');
}
const body = sourceCode.replace(exportLine, 'const init = ').split('\n').map(line => line.trim()).join('\n');
const artifact = `define([],function(){'use strict';\n${body}\nreturn {init};\n});\n`;
if (process.argv.includes('--check')) {
    if (readFileSync(output, 'utf8').replaceAll('\r\n', '\n') !== artifact) {
        throw new Error('The built AMD asset is out of date.');
    }
} else {
    mkdirSync(directory, {recursive: true});
    writeFileSync(output, artifact);
}
