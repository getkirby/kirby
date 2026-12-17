import {
	beforeEach,
	describe,
	expect,
	it,
	vi,
	type MockInstance
} from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import Field from "../Field.vue";
import FileListField from "./FileListField.vue";

let get: MockInstance;

const upload = { api: "pages/test/files", template: "image" };
const state = {
	models: [],
	pagination: { limit: 20, offset: 0, page: 1, total: 0 },
	sortable: true,
	upload
};

function mount(props = {}, attrs = {}) {
	return vueMount(FileListField, {
		props: {
			endpoints: { field: "pages/test/fields/gallery" },
			name: "gallery",
			...props
		},
		attrs,
		global: {
			stubs: { "k-collection": true }
		}
	});
}

describe("k-filelist-field", () => {
	beforeEach(() => {
		get = vi.spyOn(window.panel.api, "get").mockResolvedValue(state);
		window.panel.permissions = { files: { create: true } };
		window.panel.urls.api = "/api";
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-modellist-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("passes the type to the k-field", () => {
			const wrapper = mount({ type: "files" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				type: "files"
			});
		});
	});

	// computed
	describe("addButton computed", () => {
		it("offers to upload", () => {
			const wrapper = mount();
			expect(wrapper.vm.addButton).toMatchObject({
				icon: "upload",
				text: "add"
			});
		});
	});

	describe("canAdd computed", () => {
		it("can add files with uploads and permission", async () => {
			const wrapper = mount();
			await flushPromises();
			expect(wrapper.vm.canAdd).toBe(true);
			expect(wrapper.vm.canDrop).toBe(true);
		});

		it("cannot add files without permission", async () => {
			window.panel.permissions.files.create = false;
			const wrapper = mount();
			await flushPromises();
			expect(wrapper.vm.canAdd).toBe(false);
			expect(wrapper.vm.canDrop).toBe(false);
		});

		it("cannot add files without uploads", async () => {
			get.mockResolvedValue({ ...state, upload: false });
			const wrapper = mount();
			await flushPromises();
			expect(wrapper.vm.canAdd).toBe(false);
		});
	});

	describe("icon computed", () => {
		it("is image", () => {
			const wrapper = mount();
			expect(wrapper.vm.icon).toBe("image");
		});
	});

	describe("uploadOptions computed", () => {
		it("uploads to the api of the field", async () => {
			const wrapper = mount();
			await flushPromises();
			expect(wrapper.vm.uploadOptions).toStrictEqual({
				...upload,
				url: "/api/pages/test/files"
			});
		});

		it("is null without uploads", async () => {
			get.mockResolvedValue({ ...state, upload: false });
			const wrapper = mount();
			await flushPromises();
			expect(wrapper.vm.uploadOptions).toBe(null);
		});
	});

	// methods
	describe("onAction()", () => {
		it("replaces a file", async () => {
			const replace = vi
				.spyOn(window.panel.upload, "replace")
				.mockImplementation(() => {});
			const wrapper = mount();
			await flushPromises();
			wrapper.vm.onAction("replace", { id: "a" });
			expect(replace).toHaveBeenCalledWith(
				{ id: "a" },
				wrapper.vm.uploadOptions
			);
		});

		it("replaces a file without uploads", async () => {
			const replace = vi
				.spyOn(window.panel.upload, "replace")
				.mockImplementation(() => {});
			get.mockResolvedValue({ ...state, upload: false });
			const wrapper = mount();
			await flushPromises();
			wrapper.vm.onAction("replace", { id: "a" });
			expect(replace).toHaveBeenCalledWith({ id: "a" }, null);
		});

		it("ignores other actions", async () => {
			const replace = vi.spyOn(window.panel.upload, "replace");
			const wrapper = mount();
			await flushPromises();
			wrapper.vm.onAction("delete", { id: "a" });
			expect(replace).not.toHaveBeenCalled();
		});
	});

	describe("onAdd()", () => {
		it("opens the file picker for uploads", async () => {
			const pick = vi
				.spyOn(window.panel.upload, "pick")
				.mockImplementation(() => {});
			const wrapper = mount();
			await flushPromises();
			wrapper.vm.onAdd();
			expect(pick).toHaveBeenCalledWith(wrapper.vm.uploadOptions);
		});

		it("opens nothing without permission", async () => {
			const pick = vi.spyOn(window.panel.upload, "pick");
			window.panel.permissions.files.create = false;
			const wrapper = mount();
			await flushPromises();
			wrapper.vm.onAdd();
			expect(pick).not.toHaveBeenCalled();
		});
	});

	describe("onDrop()", () => {
		it("uploads the dropped files", async () => {
			const open = vi
				.spyOn(window.panel.upload, "open")
				.mockImplementation(() => {});
			const wrapper = mount();
			await flushPromises();
			wrapper.vm.onDrop(["a.jpg"]);
			expect(open).toHaveBeenCalledWith(["a.jpg"], wrapper.vm.uploadOptions);
		});

		it("ignores dropped files without permission", async () => {
			const open = vi.spyOn(window.panel.upload, "open");
			window.panel.permissions.files.create = false;
			const wrapper = mount();
			await flushPromises();
			wrapper.vm.onDrop(["a.jpg"]);
			expect(open).not.toHaveBeenCalled();
		});
	});

	describe("onSort()", () => {
		it("sorts the files from the offset of the page", async () => {
			const patch = vi.spyOn(window.panel.api, "patch").mockResolvedValue({});
			get.mockResolvedValue({
				...state,
				pagination: { ...state.pagination, offset: 20 }
			});
			const wrapper = mount();
			await flushPromises();
			await wrapper.vm.onSort([{ id: "b" }, { id: "a" }]);
			expect(patch).toHaveBeenCalledWith("pages/test/fields/gallery/sort", {
				files: ["b", "a"],
				index: 20
			});
		});

		it("does not sort an unsortable list", async () => {
			const patch = vi.spyOn(window.panel.api, "patch");
			get.mockResolvedValue({ ...state, sortable: false });
			const wrapper = mount();
			await flushPromises();
			expect(await wrapper.vm.onSort([{ id: "a" }])).toBe(false);
			expect(patch).not.toHaveBeenCalled();
		});
	});

	describe("refreshEvents()", () => {
		it("reloads the files after file changes", async () => {
			const on = vi.spyOn(window.panel.events, "on");
			const wrapper = mount();
			await flushPromises();
			for (const event of wrapper.vm.refreshEvents()) {
				expect(on).toHaveBeenCalledWith(event, wrapper.vm.onRefresh);
			}
			expect(wrapper.vm.refreshEvents()).toContain("file.delete");
		});
	});
});
