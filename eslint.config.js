import js from '@eslint/js';

export default [
    { ignores: ['assets/**', 'public/build/**', 'vendor/**'] },
    { ...js.configs.recommended, files: ['resources/**/*.js', 'scripts/**/*.mjs', 'tests/**/*.mjs', '*.config.js'] },
];
