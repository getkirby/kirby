<template>
	<k-field
		v-bind="$props"
		:class="['k-models-field', `k-${$options.type}-field`, $attrs.class]"
		:input="false"
		:link="undefined"
		:style="$attrs.style"
	>
		<template v-if="!disabled" #options>
			<k-button-group
				ref="buttons"
				:buttons="buttons"
				layout="collapsed"
				size="xs"
				variant="filled"
				class="k-field-options"
			/>
		</template>

		<k-dropzone :disabled="!hasDropzone" @drop="drop">
			<k-validator v-bind="{ min, max, required }" :count="value.length">
				<k-collection
					v-bind="collection"
					v-on="!disabled ? { empty: open } : {}"
					@paginate="onPaginate"
					@sort="onSort"
					@sort-change="$emit('change', $event)"
				>
					<template v-if="!disabled" #options="{ index }">
						<k-button
							:title="$t('remove')"
							icon="remove"
							@click="remove(index)"
						/>
					</template>
				</k-collection>
			</k-validator>
		</k-dropzone>
	</k-field>
</template>

<script>
import { props as FieldProps } from "@/components/Forms/Field.vue";
import { autofocus, layout } from "@/mixins/props.js";

/**
 * @displayName ModelsField
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	type: "modelpicker",
	mixins: [FieldProps, autofocus, layout],
	inheritAttrs: false,
	props: {
		empty: String,
		info: String,
		/**
		 * Number of selected items per page, all on one page if not set
		 * @since 6.0.2
		 */
		limit: Number,
		link: Boolean,
		max: Number,
		min: Number,
		/**
		 * If false, only a single item can be selected
		 */
		multiple: Boolean,
		parent: String,
		search: Boolean,
		size: String,
		text: String,
		value: {
			type: Array,
			default: () => []
		}
	},
	emits: ["change", "input"],
	data() {
		return {
			page: 1,
			selected: []
		};
	},
	computed: {
		buttons() {
			return [
				{
					autofocus: this.autofocus,
					class: "input-focus",
					icon: "checklist",
					responsive: true,
					text: this.$t("select"),
					click: () => this.open()
				}
			];
		},
		collection() {
			return {
				empty: this.emptyProps,
				items: this.selected,
				layout: this.layout,
				link: this.link,
				pagination: this.pagination,
				size: this.size,
				sortable: !this.disabled && this.selected.length > 1,
				theme: this.disabled ? "disabled" : null
			};
		},
		hasDropzone() {
			return false;
		},
		/**
		 * IDs of the selected models on the current page
		 */
		ids() {
			if (this.pagination === false) {
				return this.value;
			}

			const { limit, offset } = this.pagination;
			return this.value.slice(offset, offset + limit);
		},
		/**
		 * Type of the picked models (`file`, `page` or `user`),
		 * used to remove deleted models from the value
		 */
		modelType() {
			return null;
		},
		more() {
			return !this.max || this.max > this.value.length;
		},
		pagination() {
			if (!this.limit) {
				return false;
			}

			// stay on the last page when items are removed from it
			const pages = Math.max(1, Math.ceil(this.value.length / this.limit));
			const page = Math.min(this.page, pages);

			return {
				limit: this.limit,
				offset: (page - 1) * this.limit,
				page,
				total: this.value.length
			};
		}
	},
	watch: {
		ids: {
			handler: "fetch",
			immediate: true
		},
		"$panel.language.code"() {
			this.selected = [];
			this.fetch();
		}
	},
	mounted() {
		if (this.modelType !== null) {
			this.$events.on(`${this.modelType}.delete`, this.onDelete);
		}
	},
	unmounted() {
		if (this.modelType !== null) {
			this.$events.off(`${this.modelType}.delete`, this.onDelete);
		}
	},
	methods: {
		async fetch() {
			const items = [];
			const missing = [];

			// Loop through IDs to find out
			// which new items we need to fetch data for
			for (const id of this.ids) {
				const item = this.selected.find((item) => this.isItem(item, id));

				if (item) {
					// If we already have the item, add it to the list to recycle
					items.push(item);
				} else {
					// If we don't have the item, add it to the list to fetch
					// and add a placeholder item to the list (with the same ID
					// so we can later replace it with the actual item)
					missing.push(id);
					items.push({
						id,
						theme: "skeleton",
						image: {
							icon: "loader"
						}
					});
				}
			}

			// Replace the items with recycled items and placeholders
			this.selected = items;

			// If we have any missing items, fetch them
			if (missing.length) {
				const newItems = await this.$panel.api.get(
					this.endpoints.field + "/items",
					{ items: missing }
				);

				// Combine existing and new items in the correct order
				this.selected = this.selected.map(
					(item) =>
						newItems.find((newItem) => this.isItem(newItem, item)) ?? item
				);
			}
		},
		drop() {},
		focus() {},
		isItem(item, id) {
			if (!item) {
				return false;
			}

			if (this.$helper.object.isObject(id) === true) {
				id = id.uuid ?? id.id;
			}

			if (item.uuid) {
				return item.uuid === id;
			}

			return item.id === id;
		},
		/**
		 * Removes a deleted model from the value. The delete dialog
		 * responds with the model's identifiers under its type,
		 * e.g. `{ event: "page.delete", page: { id, uuid } }`
		 */
		onDelete(response) {
			const { id, uuid } = response?.[this.modelType] ?? {};
			const ids = [id, uuid].filter(Boolean);

			if (ids.length > 0) {
				this.removeById(...ids);
			}
		},
		onPaginate(pagination) {
			this.page = pagination.page;
		},
		onSort(items) {
			const ids = items.map((file) => file.uuid ?? file.id);
			const offset = this.pagination.offset ?? 0;

			// only the items of the current page can be sorted
			this.$emit("input", this.value.toSpliced(offset, ids.length, ...ids));
		},
		open() {
			if (this.disabled) {
				return false;
			}

			this.$panel.dialog.open(this.endpoints.field + "/picker", {
				query: {
					value: this.value
				},
				on: {
					drop: this.hasDropzone ? this.drop : undefined,
					submit: (selection) => {
						// the dialog always submits the selected IDs. Anything else,
						// e.g. a plain array, would clear the field instead of updating it
						if (Array.isArray(selection?.ids) === false) {
							return;
						}

						this.$emit("input", selection.ids);
						this.$panel.dialog.close();
					}
				}
			});
		},
		remove(index) {
			const offset = this.pagination.offset ?? 0;
			this.$emit("input", this.value.toSpliced(offset + index, 1));
		},
		removeById(...ids) {
			const value = this.value.filter((item) => ids.includes(item) === false);

			// only emit when something has actually been removed
			if (value.length !== this.value.length) {
				this.$emit("input", value);
			}
		}
	}
};
</script>
