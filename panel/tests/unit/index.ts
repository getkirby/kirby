export * from "vitest";
import { it as vitestIt, expect } from "vitest";
import type { VueWrapper, DOMWrapper } from "@vue/test-utils";

/**
 * The test file's `mount()`, or a closure around it.
 * The checks pass their attrs as first argument:
 * VTU hands props and attrs to the component alike.
 */
type Mount = (
	attrs?: Record<string, unknown>
) => VueWrapper | DOMWrapper<Element>;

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
	rendersAs(mount: Mount, tag: string, className?: string) {
		vitestIt(
			`renders a <${tag}>${className ? ` with class ${className}` : ""}`,
			() => {
				const wrapper = mount();
				expect(wrapper.element.tagName).toBe(tag);

				if (className) {
					expect(wrapper.classes()).toContain(className);
				}
			}
		);
	}
});
