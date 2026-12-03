export default [{
    files: ['amd/src/*.js'],
    languageOptions: {
        ecmaVersion: 2022,
        sourceType: 'module',
        globals: {
            document: 'readonly',
            window: 'readonly',
            performance: 'readonly',
            fetch: 'readonly',
            URL: 'readonly',
            URLSearchParams: 'readonly',
        },
    },
    rules: {
        'no-undef': 'error',
        'no-unused-vars': ['error', {caughtErrors: 'none'}],
        'no-unreachable': 'error',
        'no-unsafe-finally': 'error',
        'no-eval': 'error',
    },
}];
