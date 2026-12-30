// Mistakes only. How the code is laid out is left to whoever writes it.
import vue from 'eslint-plugin-vue';
import ts from 'typescript-eslint';

export default ts.config(
    { ignores: ['public/**', 'vendor/**', 'node_modules/**', 'storage/**', 'test-results/**'] },
    ts.configs.recommended,
    vue.configs['flat/essential'],
    { files: ['**/*.vue'], languageOptions: { parserOptions: { parser: ts.parser } } },
    // Pages and pieces have the names people use for them.
    { rules: { 'vue/multi-word-component-names': 'off' } },
);
