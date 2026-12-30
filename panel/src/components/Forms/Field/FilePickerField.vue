<script>
import ModelPickerField from "./ModelPickerField.vue";

/**
 * @displayName FilesField
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	extends: ModelPickerField,
	type: "filepicker",
	props: {
		uploads: [Boolean, Object, Array]
	},
	emits: ["change", "input"],
	computed: {
		buttons() {
			const buttons = ModelPickerField.computed.buttons.call(this);

			if (this.hasDropzone) {
				buttons.unshift({
					autofocus: this.autofocus,
					text: this.$t("upload"),
					responsive: true,
					icon: "upload",
					click: () => this.$panel.upload.pick(this.uploadOptions)
				});
			}

			return buttons;
		},
		emptyProps() {
			return {
				icon: "image",
				text:
					this.empty ??
					(this.multiple && this.max !== 1
						? this.$t("field.files.empty")
						: this.$t("field.files.empty.single"))
			};
		},
		hasDropzone() {
			return !this.disabled && this.more && this.uploads;
		},
		modelType() {
			return "file";
		},
		uploadOptions() {
			return {
				accept: this.uploads.accept,
				max: this.max,
				multiple: this.multiple,
				preview: this.uploads.preview,
				url: this.$panel.urls.api + "/" + this.endpoints.field + "/upload",
				on: {
					done: async (files) => {
						if (this.multiple === false) {
							this.selected = [];
						}

						for (const file of files) {
							if (this.selected.findIndex((f) => this.isItem(f, file)) === -1) {
								this.selected.push(file);
							}
						}

						// send the input event
						// the content object gets updated
						const value = this.selected.map((file) => file.uuid ?? file.id);
						this.$emit("input", value);

						// the `$panel.content.update()` event sends
						// the updated form value object to the server
						await this.$panel.content.update();

						// if a picker dialog is still open, refresh it
						const picked = this.$panel.dialog.value;

						if (Array.isArray(picked) === true) {
							const ids = this.mergeUploads(picked, files);

							await this.$panel.dialog.refresh({
								query: {
									...this.$panel.dialog.query,
									value: ids.map((id) => this.$helper.link.getFilePermalink(id))
								}
							});
						}
					}
				}
			};
		}
	},
	methods: {
		drop(files) {
			if (this.uploads === false) {
				return false;
			}

			return this.$panel.upload.open(files, this.uploadOptions);
		},
		/**
		 * Adds uploaded files to the picked IDs, which
		 * have to make room if `max` would be exceeded
		 */
		mergeUploads(picked, files) {
			const max = this.multiple === true ? (this.max ?? Infinity) : 1;
			const uploads = files.map((file) => file.uuid ?? file.id);
			const others = picked.filter((id) => uploads.includes(id) === false);

			return [...others.slice(0, max - uploads.length), ...uploads];
		}
	}
};
</script>
