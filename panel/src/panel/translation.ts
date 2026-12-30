import { reactive } from "vue";
import dayjs from "@/libraries/dayjs";
import { template, type StringTemplateValues } from "@/helpers/string";
import html, { escape, type HtmlData, type HtmlString } from "./html";
import State from "./state";

export type TranslationState = {
	code: string | null;
	data: StringTemplateValues;
	direction: string;
	name: string | null;
	weekday: number;
};

type Data = StringTemplateValues;

export function defaults(): TranslationState {
	return {
		code: null,
		data: {},
		direction: "ltr",
		name: null,
		weekday: 1
	};
}

/**
 * Converts a translation code like `pt_BR` into a
 * BCP 47 language tag like `pt-BR`
 */
function lang(code: string): string {
	for (const tag of [code.replace("_", "-"), code.split(/[-_@]/)[0]]) {
		try {
			return Intl.getCanonicalLocales(tag)[0];
		} catch {
			// codes like `sr@latin` or `de-sie` have no tag,
			// so try their primary language next
		}
	}

	return "en";
}

/**
 * Represents the interface language for the current user
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 */
export default function Translation() {
	const parent = State("translation", defaults());

	/**
	 * Fetches a translation string by key, optionally replacing placeholders
	 * with values from the data argument. Falls back to the given fallback
	 * string, or the key itself if no fallback is provided.
	 *
	 * @example
	 * t("key")                      // key as fallback
	 * t("key", "fallback")          // shorthand fallback
	 * t("key", { name: "…" })       // with placeholder
	 * t("key", { name: "…" }, "f")  // with placeholders and fallback
	 * t(42)                         // undefined
	 */
	function translate(key: string, fallback: string): string;
	function translate(key: string, data?: Data, fallback?: string): string;
	function translate(key: unknown, data?: Data, fallback?: string): undefined;
	function translate(
		this: { data: Data },
		key: unknown,
		data?: Data | string,
		fallback?: string
	): Data[string] | undefined {
		if (typeof key !== "string") {
			return;
		}

		if (typeof data === "string") {
			fallback = data;
			data = undefined;
		}

		const value = this.data[key] ?? fallback ?? key;

		if (typeof value !== "string") {
			return value;
		}

		return template(value, data);
	}

	/**
	 * Same as `translate()`, but marks the result as trusted HTML
	 * and escapes every filled placeholder.
	 *
	 * @example
	 * th("page.delete.confirm", { title: page.title })
	 * th("<b>{title}</b>", { title: "<script>" }) // "<b>&lt;script&gt;</b>"
	 * th("key", { link: html("<a href='#'>Link</a>") }) // passed through
	 *
	 * @since 6.0.0
	 */
	function translateHtml(key: string, fallback: string): HtmlString;
	function translateHtml(
		key: string,
		data?: HtmlData,
		fallback?: string
	): HtmlString;
	function translateHtml(
		this: { data: Data },
		key: string,
		data?: HtmlData | string,
		fallback?: string
	): HtmlString {
		if (typeof data === "string") {
			fallback = data;
			data = undefined;
		}

		return html(translate.call(this, key, escape(data ?? {}), fallback));
	}

	return reactive({
		...parent,

		/**
		 * Applies the new state and syncs document language and
		 * reading direction so the DOM reflects the active translation.
		 * Direction is also set on <body> since some elements (e.g. drag
		 * ghosts) are injected outside the Panel root.
		 * The matching dayjs locale is activated as well.
		 */
		set(state: Partial<TranslationState>): TranslationState {
			parent.set.call(this, state);

			if (this.code) {
				document.documentElement.lang = lang(this.code);
			}

			document.body.dir = this.direction;

			dayjs.locale(this.code ?? "en");

			return this.state();
		},

		translate,
		translateHtml
	});
}
