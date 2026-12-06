import { describe, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Line from "./Line.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(Line, { props, attrs });
}

describe("k-block-type-line", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "HR");
		it.inheritsNoAttrs(mount);
	});
});
