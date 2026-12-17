import { beforeEach, describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Icon from "./Icon.vue";
import OfflineWarning from "./OfflineWarning.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(OfflineWarning, {
		props,
		attrs
	});
}

describe("k-offline-warning", () => {
	beforeEach(() => {
		window.panel.isOffline = true;
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-offline-warning");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("warns about being offline", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "bolt"
			});
			expect(wrapper.find("p").text()).toBe("error.offline");
		});

		it("renders nothing while online", () => {
			window.panel.isOffline = false;
			expect(mount().html()).toBe("<!--v-if-->");
		});

		it("renders nothing on a local system", () => {
			window.panel.system.set({ isLocal: true });
			expect(mount().html()).toBe("<!--v-if-->");
		});

		it("appears when the connection drops", async () => {
			window.panel.isOffline = false;
			const wrapper = mount();
			window.panel.isOffline = true;
			await wrapper.vm.$nextTick();
			expect(wrapper.find(".k-offline-warning").exists()).toBe(true);
		});
	});
});
