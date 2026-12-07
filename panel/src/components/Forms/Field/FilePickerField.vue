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
						// the selection only holds the items of the current page
						const value = this.multiple === false ? [] : [...this.value];

						for (const file of files) {
							if (value.some((id) => this.isItem(file, id)) === false) {
								value.push(file.uuid ?? file.id);

								// recycled by `fetch()` instead of loading it again
								this.selected.push(file);
							}
						}

						// send the input event
						// the content object gets updated
						this.$emit("input", value);

						// the `$panel.content.update()` event sends
						// the updated form value object to the server
						await this.$panel.content.update();

						// if the picker dialog is still open, refresh it
						if (this.$panel.dialog.isOpen === true) {
							await this.$panel.dialog.refresh({
								query: {
									...this.$panel.dialog.query,
									value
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
		}
	}
};
</script>
