#!/usr/bin/env node
/**
 * Senselab Core API — Generador Automático de Contratos TypeScript desde OpenAPI
 *
 * Lee `storage/api-docs/api-docs.json` (generado por `php artisan l5-swagger:generate`)
 * y emite `docs/api/senselab-api.types.d.ts` con:
 *   - Interfaces TypeScript de todos los schemas de `components.schemas`
 *   - Mapa tipado de endpoints `SenselabApiPaths` y métodos HTTP soportados
 *   - Envelope estándar `SenselabApiResponse<T>` y `SenselabPaginatedResponse<T>`
 *
 * Cero dependencias externas (Node.js >= 20 ESM).
 * Uso:
 *   pnpm run contracts:generate
 *   node scripts/export_ts_contracts.mjs [ruta-destino.d.ts]
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..');

const inputPath = path.join(rootDir, 'storage', 'api-docs', 'api-docs.json');
const outputPath = process.argv[2]
    ? path.resolve(process.cwd(), process.argv[2])
    : path.join(rootDir, 'docs', 'api', 'senselab-api.types.d.ts');

if (!fs.existsSync(inputPath)) {
    console.error(`Error: No se encontró ${inputPath}. Ejecuta primero: php artisan l5-swagger:generate`);
    process.exit(1);
}

const spec = JSON.parse(fs.readFileSync(inputPath, 'utf8'));
const versionFilePath = path.join(rootDir, 'VERSION');
const fallbackVersion = fs.existsSync(versionFilePath)
    ? fs.readFileSync(versionFilePath, 'utf8').trim()
    : '6.0.0';
const apiVersion = spec.info?.version ?? fallbackVersion;

function sanitizeIdentifier(name) {
    const cleaned = String(name).replace(/[^a-zA-Z0-9_]/g, '_');
    return /^[0-9]/.test(cleaned) ? `Schema_${cleaned}` : cleaned;
}

function schemaToTs(schema, indent = '  ') {
    if (!schema || typeof schema !== 'object') {
        return 'unknown';
    }

    if (schema.$ref) {
        const refName = schema.$ref.split('/').pop();
        return sanitizeIdentifier(refName);
    }

    if (Array.isArray(schema.oneOf) && schema.oneOf.length > 0) {
        return schema.oneOf.map((s) => schemaToTs(s, indent)).join(' | ');
    }

    if (Array.isArray(schema.anyOf) && schema.anyOf.length > 0) {
        return schema.anyOf.map((s) => schemaToTs(s, indent)).join(' | ');
    }

    if (Array.isArray(schema.allOf) && schema.allOf.length > 0) {
        return schema.allOf.map((s) => schemaToTs(s, indent)).join(' & ');
    }

    if (Array.isArray(schema.enum) && schema.enum.length > 0) {
        const union = schema.enum.map((v) => JSON.stringify(v)).join(' | ');
        return schema.nullable ? `(${union}) | null` : union;
    }

    let baseType = 'unknown';

    switch (schema.type) {
        case 'string':
            baseType = 'string';
            break;
        case 'integer':
        case 'number':
            baseType = 'number';
            break;
        case 'boolean':
            baseType = 'boolean';
            break;
        case 'array':
            baseType = `Array<${schemaToTs(schema.items, indent)}>`;
            break;
        case 'object':
        default:
            if (schema.properties && typeof schema.properties === 'object') {
                const requiredSet = new Set(Array.isArray(schema.required) ? schema.required : []);
                const lines = Object.entries(schema.properties).map(([propName, propSchema]) => {
                    const safeKey = /^[a-zA-Z_$][a-zA-Z0-9_$]*$/.test(propName)
                        ? propName
                        : JSON.stringify(propName);
                    const optionalFlag = requiredSet.has(propName) ? '' : '?';
                    return `${indent}  ${safeKey}${optionalFlag}: ${schemaToTs(propSchema, indent + '  ')};`;
                });
                baseType = `{\n${lines.join('\n')}\n${indent}}`;
            } else if (schema.additionalProperties && typeof schema.additionalProperties === 'object') {
                baseType = `Record<string, ${schemaToTs(schema.additionalProperties, indent)}>`;
            } else if (schema.type === 'object') {
                baseType = 'Record<string, unknown>';
            }
            break;
    }

    return schema.nullable ? `${baseType} | null` : baseType;
}

const schemas = spec.components?.schemas ?? {};
const schemaNames = Object.keys(schemas).sort();
const paths = spec.paths ?? {};
const pathEntries = Object.keys(paths).sort();

const httpMethods = new Set(['get', 'post', 'put', 'patch', 'delete', 'options', 'head']);

const outputLines = [
    '/**',
    ' * ============================================================================',
    ' * AUTO-GENERATED FILE — DO NOT EDIT MANUALLY',
    ` * Source: storage/api-docs/api-docs.json (${spec.info?.title ?? 'Senselab Core API'} v${apiVersion})`,
    ` * Schemas: ${schemaNames.length} | Paths: ${pathEntries.length}`,
    ' * Regenerate with: php artisan l5-swagger:generate && pnpm run contracts:generate',
    ' * ============================================================================',
    ' */',
    '',
    `export type SenselabApiVersion = ${JSON.stringify(apiVersion)};`,
    '',
    'export interface SenselabApiResponse<T = unknown> {',
    '  success: boolean;',
    '  code?: number;',
    '  message?: string;',
    '  data?: T;',
    '  errors?: Record<string, string[]>;',
    '  meta?: Record<string, unknown>;',
    '  trace_id?: string;',
    '}',
    '',
    'export interface SenselabPaginationLinks {',
    '  first: string | null;',
    '  last: string | null;',
    '  prev: string | null;',
    '  next: string | null;',
    '}',
    '',
    'export interface SenselabPaginationMeta {',
    '  current_page: number;',
    '  from: number | null;',
    '  last_page: number;',
    '  per_page: number;',
    '  to: number | null;',
    '  total: number;',
    '  path?: string;',
    '}',
    '',
    'export interface SenselabPaginatedResponse<T = unknown> {',
    '  data: T[];',
    '  links?: SenselabPaginationLinks;',
    '  meta?: SenselabPaginationMeta;',
    '  success?: boolean;',
    '  message?: string;',
    '}',
    '',
    'export interface SenselabCursorPaginationMeta {',
    "  pagination_mode: 'cursor';",
    '  per_page: number;',
    '  next_cursor: string | null;',
    '  prev_cursor: string | null;',
    '  has_more: boolean;',
    '}',
    '',
    'export interface SenselabCursorPaginatedResponse<T = unknown> {',
    '  success: boolean;',
    '  data: T[];',
    '  meta: SenselabCursorPaginationMeta;',
    '  links: {',
    '    next: string | null;',
    '    prev: string | null;',
    '  };',
    '}',
    '',
    '// ============================================================================',
    '// OPENAPI COMPONENT SCHEMAS',
    '// ============================================================================',
    '',
];

for (const name of schemaNames) {
    const safeName = sanitizeIdentifier(name);
    const tsType = schemaToTs(schemas[name], '');
    if (tsType.startsWith('{')) {
        outputLines.push(`export interface ${safeName} ${tsType}`);
    } else {
        outputLines.push(`export type ${safeName} = ${tsType};`);
    }
    outputLines.push('');
}

outputLines.push('// ============================================================================');
outputLines.push('// OPENAPI ENDPOINT CATALOG');
outputLines.push('// ============================================================================');
outputLines.push('');
outputLines.push('export interface SenselabApiPaths {');

for (const routePath of pathEntries) {
    const methodsObj = paths[routePath] ?? {};
    const ops = Object.entries(methodsObj)
        .filter(([method]) => httpMethods.has(method.toLowerCase()))
        .map(([method, op]) => {
            const opId = op?.operationId ? JSON.stringify(op.operationId) : 'string';
            return `${method.toUpperCase()}: { operationId: ${opId} }`;
        });
    if (ops.length > 0) {
        outputLines.push(`  ${JSON.stringify(routePath)}: { ${ops.join('; ')} };`);
    }
}

outputLines.push('}');
outputLines.push('');
outputLines.push('export type SenselabApiPath = keyof SenselabApiPaths;');
outputLines.push('');

fs.mkdirSync(path.dirname(outputPath), { recursive: true });
fs.writeFileSync(outputPath, outputLines.join('\n'), 'utf8');

console.log(`✓ Contratos TypeScript generados en ${path.relative(rootDir, outputPath)} (${schemaNames.length} schemas, ${pathEntries.length} endpoints).`);
