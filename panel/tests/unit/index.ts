export * from "vitest";
import { it as vitestIt, expect } from "vitest";
import type { VueWrapper, DOMWrapper } from "@vue/test-utils";
import type { Component } from "vue";
import * as components from "@/components/index";

/**
 * The test file's `mount()`, or a closure around it.
 * The checks pass their attrs as first argument:
 * VTU hands props and attrs to the component alike.
 */
type Mount = (
	attrs?: Record<string, unknown>
) => VueWrapper | DOMWrapper<Element>;

/**
 * Returns the name the component is registered with
 */
function name(component: Component): string {
	for (const [key, value] of Object.entries(components)) {
		if (value === component) {
			return key;
		}
	}

	throw new Error("The component is not registered");
}

export const it = Object.assign(vitestIt, {
	acceptsClass(mount: Mount) {
		vitestIt("accepts a custom class", () => {
			const wrapper = mount({ class: "my-class" });
			expect(wrapper.classes()).toContain("my-class");
		});
	},
	acceptsStyle(mount: Mount) {
		vitestIt("accepts a custom style", () => {
			const wrapper = mount({ style: { "--foo:": "bar" } });
			expect(wrapper.attributes("style")).toContain("--foo");
		});

		vitestIt("accepts a custom style as string", () => {
			const wrapper = mount({ style: "--foo: bar" });
			expect(wrapper.attributes("style")).toContain("--foo: bar");
		});
	},
	inheritsNoAttrs(mount: Mount) {
		// not a `data-*` attribute, which the Panel keeps on every component
		vitestIt("does not inherit random attrs", () => {
			const wrapper = mount({ foo: "bar" });
			expect(wrapper.attributes("foo")).toBeUndefined();
		});
	},
	/**
	 * Expects the element, or the component
	 * the root element belongs to
	 */
	rendersAs(mount: Mount, root: string | Component, className?: string) {
		const tag = typeof root === "string" ? root : name(root);

		vitestIt(
			`renders a <${tag}>${className ? ` with class ${className}` : ""}`,
			() => {
				const wrapper = mount();

				if (typeof root === "string") {
					expect(wrapper.element.tagName).toBe(root);
				} else {
					expect(wrapper.findComponent(root).element).toBe(wrapper.element);
				}

				if (className) {
					expect(wrapper.classes()).toContain(className);
				}
			}
		);
	}
});
