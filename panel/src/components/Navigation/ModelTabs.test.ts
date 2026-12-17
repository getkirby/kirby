import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Tabs from "@/components/Layout/Tabs.vue";
import ModelTabs from "./ModelTabs.vue";

const tabs = [
	{
		name: "main",
		fields: ["headline", "subheadline", "Text"]
	},
	{
		name: "meta",
		fields: ["seo"]
	}
];

type Badge = { text: number } | undefined;

function mount(props = {}, attrs = {}) {
	return vueMount(ModelTabs, {
		props: { tab: "main", tabs, ...props },
		attrs
	});
}

/**
 * Returns the badges of the tabs that reach k-tabs
 */
function badges(diff = {}): Badge[] {
	const wrapper = mount({ diff });
	const received = wrapper.findComponent(Tabs).props("tabs") as {
		badge: Badge;
	}[];
	return received.map((tab) => tab.badge);
}

describe("k-model-tabs", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Tabs, "k-model-tabs");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// computed
	describe("withBadges computed", () => {
		it("counts the changed fields of a tab", () => {
			expect(
				badges({ headline: "a", subheadline: "b", seo: "c" })
			).toStrictEqual([{ text: 2 }, { text: 1 }]);
		});

		it("compares the field names case-insensitively", () => {
			expect(badges({ text: "a" })).toStrictEqual([{ text: 1 }, undefined]);
		});

		it("has no badge without changes", () => {
			expect(badges()).toStrictEqual([undefined, undefined]);
		});
	});
});
