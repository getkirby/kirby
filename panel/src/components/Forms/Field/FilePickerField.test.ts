import {
	beforeEach,
	describe,
	expect,
	it,
	vi,
	type MockInstance
} from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import Collection from "@/components/Collection/Collection.vue";
import Dropzone from "@/components/Layout/Dropzone.vue";
import Field from "../Field.vue";
import FilePickerField from "./FilePickerField.vue";

let get: MockInstance;

function mount(props = {}, attrs = {}) {
	return vueMount(FilePickerField, {
		props: {
			endpoints: { field: "pages/test/fields/gallery" },
			name: "gallery",
			value: [],
			...props
		},
		attrs,
		global: {
			stubs: { "k-collection": true }
		}
	});
}

// the buttons render in the options slot of the k-field
function buttons(wrapper: ReturnType<typeof mount>) {
	return wrapper.vm.buttons;
}

describe("k-filepicker-field", () => {
	beforeEach(() => {
		get = vi.spyOn(window.panel.api, "get").mockResolvedValue([]);
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-filepicker-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// computed
	describe("buttons computed", () => {
		it("offers only to select without uploads", () => {
			const wrapper = mount();
			expect(buttons(wrapper).map((button) => button.icon)).toStrictEqual([
				"checklist"
			]);
		});

		it("offers to upload before selecting", () => {
			const pick = vi
				.spyOn(window.panel.upload, "pick")
				.mockImplementation(() => {});
			const wrapper = mount({ autofocus: true, uploads: {} });
			const [upload, select] = buttons(wrapper);
			expect(upload).toMatchObject({
				autofocus: true,
				icon: "upload",
				text: "upload"
			});
			expect(select.icon).toBe("checklist");
			upload.click();
			expect(pick).toHaveBeenCalledWith(wrapper.vm.uploadOptions);
		});
	});

	describe("emptyProps computed", () => {
		function empty(props = {}) {
			const wrapper = mount(props);
			return wrapper.findComponent(Collection).props("empty");
		}

		it("asks for a single file by default", () => {
			expect(empty()).toStrictEqual({
				icon: "image",
				text: "field.files.empty.single"
			});
		});

		it("asks for files when multiple can be selected", () => {
			expect(empty({ multiple: true }).text).toBe("field.files.empty");
		});

		it("prefers the empty prop", () => {
			expect(empty({ empty: "No images yet" }).text).toBe("No images yet");
		});
	});

	describe("hasDropzone computed", () => {
		it("accepts dropped files with uploads", () => {
			const wrapper = mount({ uploads: {} });
			expect(wrapper.vm.hasDropzone).toBeTruthy();
			expect(wrapper.findComponent(Dropzone).props()).toMatchObject({
				disabled: false
			});
		});

		it.each([
			["without uploads", {}],
			["when disabled", { disabled: true, uploads: {} }],
			["when full", { max: 1, uploads: {}, value: ["a"] }]
		])("accepts no dropped files %s", async (_, props) => {
			get.mockResolvedValue([{ id: "a" }]);
			const wrapper = mount(props);
			await flushPromises();
			expect(wrapper.vm.hasDropzone).toBeFalsy();
		});
	});

	describe("uploadOptions computed", () => {
		it("uploads to the field", () => {
			window.panel.urls.api = "/api";
			const wrapper = mount({
				max: 3,
				multiple: true,
				uploads: { accept: "image/*", preview: { ratio: "1/1" } }
			});
			expect(wrapper.vm.uploadOptions).toMatchObject({
				accept: "image/*",
				max: 3,
				multiple: true,
				preview: { ratio: "1/1" },
				url: "/api/pages/test/fields/gallery/upload"
			});
		});

		it("adds the uploaded files to the selection", async () => {
			const update = vi
				.spyOn(window.panel.content, "update")
				.mockResolvedValue(true);
			get.mockResolvedValue([{ id: "a", uuid: "file://a" }]);
			const wrapper = mount({
				multiple: true,
				uploads: {},
				value: ["file://a"]
			});
			await flushPromises();
			await wrapper.vm.uploadOptions.on.done([
				{ id: "a", uuid: "file://a" },
				{ id: "b", uuid: "file://b" }
			]);
			expect(wrapper.emitted("input")).toStrictEqual([
				[["file://a", "file://b"]]
			]);
			expect(update).toHaveBeenCalledOnce();
		});

		it("replaces the selection for a single file", async () => {
			vi.spyOn(window.panel.content, "update").mockResolvedValue(true);
			get.mockResolvedValue([{ id: "a", uuid: "file://a" }]);
			const wrapper = mount({
				multiple: false,
				uploads: {},
				value: ["file://a"]
			});
			await flushPromises();
			await wrapper.vm.uploadOptions.on.done([{ id: "b", uuid: "file://b" }]);
			expect(wrapper.emitted("input")).toStrictEqual([[["file://b"]]]);
		});

		it("refreshes an open picker dialog with its unsaved selection", async () => {
			vi.spyOn(window.panel.content, "update").mockResolvedValue(true);
			const refresh = vi
				.spyOn(window.panel.dialog, "refresh")
				.mockResolvedValue({} as never);
			await window.panel.dialog.open({
				component: "k-model-picker-dialog",
				props: { value: ["file://a"] },
				query: { page: 2 }
			});
			const wrapper = mount({ multiple: true, uploads: {} });
			await wrapper.vm.uploadOptions.on.done([{ id: "b", uuid: "file://b" }]);
			expect(refresh).toHaveBeenCalledWith({
				query: { page: 2, value: ["/@/file/a", "/@/file/b"] }
			});
			await window.panel.dialog.close(true);
		});

		it("does not refresh other dialogs", async () => {
			vi.spyOn(window.panel.content, "update").mockResolvedValue(true);
			const refresh = vi.spyOn(window.panel.dialog, "refresh");
			await window.panel.dialog.open({
				component: "k-form-dialog",
				props: { value: { title: "Test" } }
			});
			const wrapper = mount({ multiple: true, uploads: {} });
			await wrapper.vm.uploadOptions.on.done([{ id: "b", uuid: "file://b" }]);
			expect(refresh).not.toHaveBeenCalled();
			await window.panel.dialog.close(true);
		});
	});

	// lifecycle
	describe("mounted hook", () => {
		it("listens to deleted files until unmounted", () => {
			const on = vi.spyOn(window.panel.events, "on");
			const off = vi.spyOn(window.panel.events, "off");
			const wrapper = mount();
			const handler = wrapper.vm.onDelete;
			expect(on).toHaveBeenCalledWith("file.delete", handler);
			wrapper.unmount();
			expect(off).toHaveBeenCalledWith("file.delete", handler);
		});
	});

	// methods
	describe("drop()", () => {
		it("uploads the dropped files", () => {
			const open = vi
				.spyOn(window.panel.upload, "open")
				.mockImplementation(() => {});
			const wrapper = mount({ uploads: {} });
			wrapper.vm.drop(["a.jpg"]);
			expect(open).toHaveBeenCalledWith(["a.jpg"], wrapper.vm.uploadOptions);
		});

		it("ignores dropped files when uploads are turned off", () => {
			const open = vi.spyOn(window.panel.upload, "open");
			const wrapper = mount({ uploads: false });
			expect(wrapper.vm.drop(["a.jpg"])).toBe(false);
			expect(open).not.toHaveBeenCalled();
		});
	});

	describe("onDelete()", () => {
		it("removes the deleted file by uuid", () => {
			const wrapper = mount({ value: ["file://a", "file://b"] });
			wrapper.vm.onDelete({
				event: "file.delete",
				file: { id: "test/a.jpg", uuid: "file://a" }
			});
			expect(wrapper.emitted("input")).toStrictEqual([[["file://b"]]]);
		});

		it("removes the deleted file by id", () => {
			const wrapper = mount({ value: ["test/a.jpg", "test/b.jpg"] });
			wrapper.vm.onDelete({
				event: "file.delete",
				file: { id: "test/a.jpg", uuid: null }
			});
			expect(wrapper.emitted("input")).toStrictEqual([[["test/b.jpg"]]]);
		});

		it("does not emit for files that are not selected", () => {
			const wrapper = mount({ value: ["file://a"] });
			wrapper.vm.onDelete({
				event: "file.delete",
				file: { id: "test/c.jpg", uuid: "file://c" }
			});
			expect(wrapper.emitted("input")).toBeUndefined();
		});

		it("does not emit without file in the response", () => {
			const wrapper = mount({ value: ["file://a"] });
			wrapper.vm.onDelete({ event: "file.delete", redirect: null });
			expect(wrapper.emitted("input")).toBeUndefined();
		});
	});

	describe("mergeUploads()", () => {
		it.each([
			["adds", { multiple: true }, ["a", "b"], ["c"], ["a", "b", "c"]],
			["does not repeat", { multiple: true }, ["a", "b"], ["b"], ["a", "b"]],
			[
				"makes room for",
				{ max: 3, multiple: true },
				["a", "b", "c"],
				["d"],
				["a", "b", "d"]
			],
			[
				"replaces the pick with a max of 1 with",
				{ max: 1, multiple: true },
				["a"],
				["b"],
				["b"]
			],
			["replaces a single pick with", { multiple: false }, ["a"], ["b"], ["b"]]
		])("%s uploads", (_, props, picked, uploads, expected) => {
			const wrapper = mount({ uploads: {}, ...props });
			const files = uploads.map((id) => ({ id }));
			expect(wrapper.vm.mergeUploads(picked, files)).toStrictEqual(expected);
		});
	});
});
