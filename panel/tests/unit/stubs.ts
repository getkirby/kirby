import {
	h,
	type Component,
	type ComponentOptions,
	type ComponentPublicInstance
} from "vue";

type Option = "emits" | "methods" | "props";
type Options = Record<string, unknown>;

/**
 * Merges an option of the component with the ones
 * of the component it extends and of its mixins
 */
function merge(
	component: ComponentOptions,
	option: Option
): Options | undefined {
	let merged: Options | undefined;

	for (const parent of [component.extends, ...(component.mixins ?? [])]) {
		const inherited = parent !== undefined ? merge(parent, option) : undefined;

		if (inherited !== undefined) {
			merged = { ...merged, ...inherited };
		}
	}

	const value = component[option];

	if (Array.isArray(value) === true) {
		return {
			...merged,
			...Object.fromEntries(value.map((key) => [key, null]))
		};
	}

	if (value !== undefined) {
		return { ...merged, ...value };
	}

	return merged;
}

/**
 * Stubs the component like VTU does, with its props, but also
 * with its events, so that emitting an unknown one fails the test,
 * and with its methods, which do nothing but can be spied on
 */
export function stub(component: Component, tag: string): ComponentOptions {
	const real = component as ComponentOptions;
	const emits = merge(real, "emits");
	const methods = merge(real, "methods") ?? {};

	return {
		name: tag,
		props: merge(real, "props") ?? {},
		emits: emits !== undefined ? Object.keys(emits) : undefined,
		methods: Object.fromEntries(
			Object.keys(methods).map((method) => [method, () => {}])
		),
		render(this: ComponentPublicInstance) {
			return h(tag + "-stub", this.$slots.default?.());
		}
	};
}
