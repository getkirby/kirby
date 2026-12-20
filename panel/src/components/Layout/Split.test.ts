import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Split from "./Split.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(Split, {
		props,
		attrs,
		slots: {
			start: "<p class='start'>Start</p>",
			end: "<p class='end'>End</p>"
		}
	});
}

/**
 * Sizes the split and its first pane, as the resize observer reports
 * them, and lays out the first pane like the styles with the given sizes
 */
async function measure(
	wrapper: ReturnType<typeof mount>,
	box: { width?: number; height?: number },
	pane: { width?: number; height?: number },
	{ min = 0, max = Infinity } = {}
) {
	const [first] = wrapper.findAll(".k-split-pane");
	const dimension = wrapper.vm.dimension;
	const size = box[dimension] ?? 0;

	vi.spyOn(first.element, "getBoundingClientRect").mockImplementation(() => {
		const style = wrapper.element.style;
		const split = (parseFloat(style.getPropertyValue("--split")) / 100) * size;
		const length = Math.min(max, Math.max(min, Math.min(split, size - min)));
		return DOMRect.fromRect({ [dimension]: length });
	});

	wrapper.element.dispatchEvent(new CustomEvent("resize", { detail: box }));
	first.element.dispatchEvent(new CustomEvent("resize", { detail: pane }));
	await wrapper.vm.$nextTick();
}

describe("k-split", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-split");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("renders a focusable separator between the panes", () => {
			const children = mount().element.children;
			expect([...children].map((child) => child.className)).toStrictEqual([
				"k-split-pane",
				"k-split-handle",
				"k-split-pane"
			]);
			expect(children[1].getAttribute("role")).toBe("separator");
			expect(children[1].getAttribute("tabindex")).toBe("0");
		});

		it("points the separator to the first pane", () => {
			const [pane, handle] = mount().element.children;
			expect(pane.id).not.toBe("");
			expect(handle.getAttribute("aria-controls")).toBe(pane.id);
		});
	});

	// props
	describe("axis prop", () => {
		it("places the panes next to each other by default", () => {
			const wrapper = mount();
			const handle = wrapper.find(".k-split-handle");
			expect(wrapper.attributes("data-axis")).toBe("inline");
			expect(handle.attributes("aria-orientation")).toBe("vertical");
		});

		it("places the panes above each other", () => {
			const wrapper = mount({ axis: "block" });
			const handle = wrapper.find(".k-split-handle");
			expect(wrapper.attributes("data-axis")).toBe("block");
			expect(handle.attributes("aria-orientation")).toBe("horizontal");
		});
	});

	describe("label prop", () => {
		it("labels the handle", () => {
			const handle = (props = {}) => mount(props).find(".k-split-handle");
			expect(handle().attributes("aria-label")).toBe("resize");
			expect(handle({ label: "Resize preview" }).attributes("aria-label")).toBe(
				"Resize preview"
			);
		});
	});

	describe("max prop", () => {
		it("limits the first pane", () => {
			const style = mount({ max: "40rem" }).element.style;
			expect(style.getPropertyValue("--split-max")).toBe("40rem");
		});
	});

	describe("min prop", () => {
		it("keeps both panes from shrinking further", () => {
			const style = mount({ min: "20rem" }).element.style;
			expect(style.getPropertyValue("--split-min")).toBe("20rem");
		});
	});

	describe("value prop", () => {
		it("splits in half by default", () => {
			const style = mount().element.style;
			expect(style.getPropertyValue("--split")).toBe("50%");
		});

		it("gives the first pane its share", () => {
			const style = mount({ value: 30 }).element.style;
			expect(style.getPropertyValue("--split")).toBe("30%");
		});
	});

	// computed
	describe("share computed", () => {
		it("reports the value until the panes are measured", () => {
			const handle = mount({ value: 30 }).find(".k-split-handle");
			expect(handle.attributes("aria-valuenow")).toBe("30");
		});

		it("reports the share as shown", async () => {
			// e.g. kept from the value by the min or max sizes
			const wrapper = mount({ value: 90 });
			await measure(wrapper, { width: 1000 }, { width: 754 });
			const handle = wrapper.find(".k-split-handle");
			expect(handle.attributes("aria-valuenow")).toBe("75");
		});

		it("measures the heights with the block axis", async () => {
			const wrapper = mount({ axis: "block" });
			await measure(
				wrapper,
				{ width: 100, height: 400 },
				{ width: 100, height: 100 }
			);
			const handle = wrapper.find(".k-split-handle");
			expect(handle.attributes("aria-valuenow")).toBe("25");
		});
	});

	// watch
	describe("value watcher", () => {
		it("follows the value", async () => {
			const wrapper = mount();
			await wrapper.setProps({ value: 40 });
			expect(wrapper.element.style.getPropertyValue("--split")).toBe("40%");
		});
	});

	// lifecycle
	describe("beforeUnmount hook", () => {
		it("stops observing the split and its first pane", () => {
			const unobserve = vi.spyOn(window.panel.observers.resize, "unobserve");
			const wrapper = mount();
			const [pane] = wrapper.findAll(".k-split-pane");
			const element = wrapper.element;
			wrapper.unmount();

			expect(unobserve).toHaveBeenCalledWith(element);
			expect(unobserve).toHaveBeenCalledWith(pane.element);
		});
	});

	describe("mounted hook", () => {
		it("observes the split and its first pane", () => {
			const observe = vi.spyOn(window.panel.observers.resize, "observe");
			const wrapper = mount();
			const [pane] = wrapper.findAll(".k-split-pane");

			expect(observe).toHaveBeenCalledWith(wrapper.element);
			expect(observe).toHaveBeenCalledWith(pane.element);
		});
	});

	// methods
	describe("onDrag()", () => {
		it("follows the pointer", async () => {
			const wrapper = mount();
			const handle = wrapper.find(".k-split-handle");
			await measure(wrapper, { width: 1000 }, { width: 500 });

			await handle.trigger("pointerdown", { clientX: 500 });
			await handle.trigger("pointermove", { clientX: 600 });

			expect(wrapper.emitted("input")).toStrictEqual([[60]]);
		});

		it("follows the pointer in RTL", async () => {
			vi.spyOn(window.panel, "direction", "get").mockReturnValue("rtl");
			const wrapper = mount();
			const handle = wrapper.find(".k-split-handle");
			await measure(wrapper, { width: 1000 }, { width: 500 });

			await handle.trigger("pointerdown", { clientX: 500 });
			await handle.trigger("pointermove", { clientX: 600 });

			expect(wrapper.emitted("input")).toStrictEqual([[40]]);
		});

		it("follows the pointer down with the block axis, also in RTL", async () => {
			vi.spyOn(window.panel, "direction", "get").mockReturnValue("rtl");
			const wrapper = mount({ axis: "block" });
			const handle = wrapper.find(".k-split-handle");
			await measure(wrapper, { height: 400 }, { height: 200 });

			await handle.trigger("pointerdown", { clientY: 200 });
			await handle.trigger("pointermove", { clientY: 240 });

			expect(wrapper.emitted("input")).toStrictEqual([[60]]);
		});

		it("starts from the pane as shown", async () => {
			const wrapper = mount({ value: 90 });
			const handle = wrapper.find(".k-split-handle");
			await measure(wrapper, { width: 1000 }, { width: 750 });

			await handle.trigger("pointerdown", { clientX: 750 });
			await handle.trigger("pointermove", { clientX: 740 });

			expect(wrapper.emitted("input")).toStrictEqual([[74]]);
		});

		it("stops at the sizes", async () => {
			const wrapper = mount();
			const handle = wrapper.find(".k-split-handle");
			await measure(
				wrapper,
				{ width: 1000 },
				{ width: 500 },
				{ min: 200, max: 700 }
			);

			await handle.trigger("pointerdown", { clientX: 500 });
			await handle.trigger("pointermove", { clientX: 100 });
			await handle.trigger("pointermove", { clientX: 50 });
			await handle.trigger("pointermove", { clientX: 900 });
			await handle.trigger("pointermove", { clientX: 950 });

			expect(wrapper.emitted("input")).toStrictEqual([[20], [70]]);
		});

		it("keeps the browser from dragging content", () => {
			const wrapper = mount();
			const event = new Event("pointerdown", { cancelable: true });
			wrapper.find(".k-split-handle").element.dispatchEvent(event);
			expect(event.defaultPrevented).toBe(true);
		});

		it("stops when the pointer is released", async () => {
			const wrapper = mount();
			const handle = wrapper.find(".k-split-handle");
			await measure(wrapper, { width: 1000 }, { width: 500 });

			await handle.trigger("pointerdown", { clientX: 500 });
			await handle.trigger("lostpointercapture");
			await handle.trigger("pointermove", { clientX: 600 });

			expect(wrapper.emitted("input")).toBeUndefined();
		});
	});

	describe("onKey()", () => {
		async function press(
			props: object,
			key: string,
			{
				rtl = false,
				...sizes
			}: { rtl?: boolean; min?: number; max?: number } = {}
		) {
			if (rtl === true) {
				vi.spyOn(window.panel, "direction", "get").mockReturnValue("rtl");
			}

			const wrapper = mount(props);
			await measure(
				wrapper,
				{ width: 1000, height: 1000 },
				{ width: 500, height: 500 },
				sizes
			);
			await wrapper.find(".k-split-handle").trigger("keydown", { key });
			return wrapper.emitted("input");
		}

		it("moves along the inline axis", async () => {
			expect(await press({}, "ArrowLeft")).toStrictEqual([[48]]);
			expect(await press({}, "ArrowRight")).toStrictEqual([[52]]);
			expect(await press({}, "ArrowUp")).toBeUndefined();
		});

		it("moves along the inline axis in RTL", async () => {
			expect(await press({}, "ArrowLeft", { rtl: true })).toStrictEqual([[52]]);
		});

		it("moves along the block axis", async () => {
			const props = { axis: "block" };
			expect(await press(props, "ArrowUp")).toStrictEqual([[48]]);
			expect(await press(props, "ArrowDown")).toStrictEqual([[52]]);
			expect(await press(props, "ArrowLeft")).toBeUndefined();
			expect(await press(props, "ArrowUp", { rtl: true })).toStrictEqual([
				[48]
			]);
		});

		it("moves to the edges", async () => {
			expect(await press({}, "Home")).toStrictEqual([[0]]);
			expect(await press({}, "End")).toStrictEqual([[100]]);
		});

		it("moves to the sizes", async () => {
			const sizes = { min: 200, max: 700 };
			expect(await press({}, "Home", sizes)).toStrictEqual([[20]]);
			expect(await press({}, "End", sizes)).toStrictEqual([[70]]);
		});

		it("starts from the pane as shown", async () => {
			// stored 90, shown 50
			expect(await press({ value: 90 }, "ArrowLeft")).toStrictEqual([[48]]);
		});
	});

	describe("resize()", () => {
		it("sets the share of the first pane", async () => {
			const wrapper = mount();
			wrapper.vm.resize(30);
			await wrapper.vm.$nextTick();

			expect(wrapper.element.style.getPropertyValue("--split")).toBe("30%");
			expect(wrapper.emitted("input")).toStrictEqual([[30]]);
		});

		it("keeps the share between 0 and 100", () => {
			const wrapper = mount();
			wrapper.vm.resize(-10);
			wrapper.vm.resize(120);

			expect(wrapper.emitted("input")).toStrictEqual([[0], [100]]);
		});

		it("keeps the share as shown", async () => {
			const wrapper = mount();
			await measure(wrapper, { width: 1000 }, { width: 500 }, { min: 200 });
			wrapper.vm.resize(10);
			await wrapper.vm.$nextTick();
			wrapper.vm.resize(5);

			expect(wrapper.element.style.getPropertyValue("--split")).toBe("20%");
			expect(wrapper.emitted("input")).toStrictEqual([[20]]);
		});
	});

	// events
	describe("change event", () => {
		it("emits the share when the drag ends", async () => {
			const wrapper = mount();
			const handle = wrapper.find(".k-split-handle");
			await measure(wrapper, { width: 1000 }, { width: 500 });

			await handle.trigger("pointerdown", { clientX: 500 });
			await handle.trigger("pointermove", { clientX: 550 });
			await handle.trigger("pointermove", { clientX: 600 });
			expect(wrapper.emitted("change")).toBeUndefined();

			await handle.trigger("lostpointercapture");
			expect(wrapper.emitted("change")).toStrictEqual([[60]]);
		});

		it("doesn't emit when the drag ends where it started", async () => {
			const wrapper = mount();
			const handle = wrapper.find(".k-split-handle");
			await measure(wrapper, { width: 1000 }, { width: 500 });

			await handle.trigger("pointerdown", { clientX: 500 });
			await handle.trigger("pointermove", { clientX: 600 });
			await handle.trigger("pointermove", { clientX: 500 });
			await handle.trigger("lostpointercapture");

			expect(wrapper.emitted("change")).toBeUndefined();
		});

		it("emits the share for each key that moves the handle", async () => {
			const wrapper = mount();
			const handle = wrapper.find(".k-split-handle");
			await measure(wrapper, { width: 1000 }, { width: 500 }, { min: 200 });

			await handle.trigger("keydown", { key: "ArrowLeft" });
			await handle.trigger("keydown", { key: "Home" });
			await handle.trigger("keydown", { key: "Home" });

			expect(wrapper.emitted("change")).toStrictEqual([[48], [20]]);
		});
	});

	// slots
	describe("end slot", () => {
		it("renders the second pane", () => {
			const [, pane] = mount().findAll(".k-split-pane");
			expect(pane.find(".end").exists()).toBe(true);
		});

		it("leaves the second pane empty without content", () => {
			// matching :empty, the styles hide it and the handle
			const wrapper = vueMount(Split, { slots: { start: "Start" } });
			const [, pane] = wrapper.findAll(".k-split-pane");
			expect(pane.element.children).toHaveLength(0);
			expect(pane.element.textContent).toBe("");
		});
	});

	describe("start slot", () => {
		it("renders the first pane", () => {
			const [pane] = mount().findAll(".k-split-pane");
			expect(pane.find(".start").exists()).toBe(true);
		});

		it("leaves the first pane empty without content", () => {
			const wrapper = vueMount(Split, { slots: { end: "End" } });
			const [pane] = wrapper.findAll(".k-split-pane");
			expect(pane.element.children).toHaveLength(0);
			expect(pane.element.textContent).toBe("");
		});
	});
});
