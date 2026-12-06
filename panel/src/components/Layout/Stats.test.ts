import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Empty from "@/components/Collection/Empty.vue";
import Stat from "./Stat.vue";
import Stats from "./Stats.vue";

const reports = [
	{ value: "50", label: "Pages" },
	{ value: "10", label: "Files" }
];

function mount(props = {}, attrs = {}) {
	return vueMount(Stats, {
		props: { reports, ...props },
		attrs
	});
}

describe("k-stats", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DL", "k-stats");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("reports prop", () => {
		it("renders a k-stat for each report", () => {
			const wrapper = mount();
			const stats = wrapper.findAllComponents(Stat).map((stat) => stat.props());
			expect(stats).toMatchObject(reports);
		});

		it("renders k-empty when no reports passed", () => {
			const wrapper = mount({ reports: [] });
			expect(wrapper.findComponent(Empty).exists()).toBe(true);
			expect(wrapper.find(".k-stats").exists()).toBe(false);
		});
	});

	describe("size prop", () => {
		it("defaults to large", () => {
			const wrapper = mount();
			expect(wrapper.attributes("data-size")).toBe("large");
		});

		it("renders value as attribute", () => {
			const wrapper = mount({ size: "small" });
			expect(wrapper.attributes("data-size")).toBe("small");
		});
	});
});
