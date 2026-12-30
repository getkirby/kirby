import globals from "globals";
import a11y from "eslint-plugin-vuejs-accessibility";
import js from "@eslint/js";
import prettier from "eslint-config-prettier";
import vitest from "@vitest/eslint-plugin";
import tseslint from "typescript-eslint";
import vue from "eslint-plugin-vue";

export default [
	// generated files
	{
		ignores: ["dist/", "tests/coverage/", "tmp/"]
	},

	js.configs.recommended,
	...tseslint.configs.recommended.map((config) => ({
		...config,
		files: ["**/*.ts"]
	})),
	...vue.configs["flat/recommended-error"],
	...a11y.configs["flat/recommended"],

	{
		files: ["**/*.vue"],
		rules: {
			//`:autofocus="autofocus"` not understood by static rule
			"vuejs-accessibility/no-autofocus": "off",

			// Panel previews uploaded files: there is no caption
			// track it can currently provide for them
			"vuejs-accessibility/media-has-caption": "off",

			// TODO:
			"vuejs-accessibility/click-events-have-key-events": "off",
			"vuejs-accessibility/label-has-for": "off",
			"vuejs-accessibility/mouse-events-have-key-events": "off",
			"vuejs-accessibility/no-static-element-interactions": "off"
		}
	},

	// Vitest rules for test files
	{
		files: ["**/*.test.js", "**/*.test.ts", "**/*.spec.js", "**/*.spec.ts"],
		plugins: {
			vitest
		},
		rules: {
			...vitest.configs.recommended.rules,
			"vitest/consistent-test-it": "error",
			"vitest/no-alias-methods": "error",
			"vitest/no-conditional-tests": "error",
			"vitest/no-duplicate-hooks": "error",
			"vitest/prefer-hooks-on-top": "error",
			"vitest/valid-title": "off"
		},
		settings: {
			vitest: {
				vitestImports: ["@test/unit"]
			}
		},
		languageOptions: {
			globals: {
				...globals.browser,
				...globals.node,
				app: "readonly"
			}
		}
	},

	prettier,
	{
		ignores: ["src/libraries/dayjs*.ts"],
		rules: {
			"no-restricted-imports": [
				"error",
				{
					paths: [
						{
							name: "dayjs",
							message: "Import dayjs from '@/libraries/dayjs' instead."
						}
					]
				}
			]
		}
	},
	{
		files: ["**/*.ts"],
		plugins: { "@typescript-eslint": tseslint.plugin },
		rules: {
			"@typescript-eslint/consistent-type-imports": "error",
			"@typescript-eslint/no-unused-vars": [
				"error",
				{ ignoreRestSiblings: true }
			]
		}
	},
	{
		files: ["src/**/*.ts", "tests/**/*.ts"],
		languageOptions: {
			parserOptions: {
				// the Vue plugin from `tsconfig.json` types imported `.vue` files
				projectService: { loadTypeScriptPlugins: true },
				extraFileExtensions: [".vue"],
				tsconfigRootDir: import.meta.dirname
			}
		},
		rules: {
			"@typescript-eslint/no-unnecessary-type-assertion": "error"
		}
	},
	{
		files: ["src/components/Forms/Writer/{Extension,Mark,Node}.ts"],
		rules: {
			"@typescript-eslint/no-unused-vars": [
				"error",
				{ args: "none", ignoreRestSiblings: true }
			]
		}
	},
	{
		files: ["**/*.test.*"],
		rules: {
			"vue/one-component-per-file": "off"
		}
	},
	{
		rules: {
			eqeqeq: "error",
			"array-callback-return": "error",
			"no-constructor-return": "error",
			"no-eval": "error",
			"no-implied-eval": "error",
			"no-new-func": "error",
			"no-self-compare": "error",
			"no-template-curly-in-string": "error",
			"no-unreachable-loop": "error",
			"no-var": "error",
			"object-shorthand": "error",
			"prefer-const": "error",
			"vuejs-accessibility/heading-has-content": [
				"error",
				{ accessibleDirectives: ["safe-html"] }
			],
			"vue/no-deprecated-html-elements": "error",
			"vue/no-duplicate-class-names": "error",
			"vue/no-potential-component-option-typo": "error",
			"vue/no-undef-directives": [
				"error",
				{ ignore: ["direction", "safe-html"] }
			],
			"vue/no-use-v-else-with-v-for": "error",
			"vue/no-useless-v-bind": "error",
			"vue/component-definition-name-casing": "off",
			"vue/html-closing-bracket-newline": [
				"error",
				{
					singleline: "never",
					multiline: "always"
				}
			],
			"vue/eqeqeq": "error",
			"vue/multi-word-component-names": "off",
			"vue/object-shorthand": "error",
			"vue/require-default-prop": "off"
		},
		languageOptions: {
			sourceType: "module",
			ecmaVersion: 2022,
			globals: {
				...globals.browser
			}
		}
	},
	{
		// Prettier keeps the whitespace of inline code examples
		// with closing brackets this rule doesn't allow
		files: ["lab/**/*.vue"],
		rules: {
			"vue/html-closing-bracket-newline": "off"
		}
	}
];
