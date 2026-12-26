<template>
	<div
		:aria-disabled="disabled"
		:class="['k-table', $attrs.class]"
		:data-responsive="responsive"
		:style="$attrs.style"
	>
		<table
			:data-disabled="disabled"
			:data-indexed="hasIndexColumn"
			:data-selecting="selecting"
			:style="{ '--table-index-width': indexWidth }"
		>
			<!-- Header row -->
			<thead>
				<tr>
					<th
						v-if="hasIndexColumn"
						data-mobile="true"
						class="k-table-index-column"
					>
						<template v-if="index !== false">#</template>
					</th>

					<th
						v-for="(column, columnIndex) in columns"
						:key="columnIndex + '-header'"
						:aria-sort="ariaSort(column)"
						:data-align="column.align"
						:data-column-id="columnIndex"
						:data-has-button="isSortable(column)"
						:data-mobile="column.mobile"
						:style="{ width: width(column.width) }"
						class="k-table-column"
						@click="
							onHeader({
								column,
								columnIndex
							})
						"
					>
						<!-- the click reaches the th and emits `header` -->
						<button v-if="isSortable(column)" type="button">
							<span class="k-table-column-label">
								<!--
									@slot Column header. Sortable columns render it inside a button, so no buttons, links or inputs
								-->
								<slot
									name="header"
									v-bind="{
										column,
										columnIndex,
										label: label(column, columnIndex)
									}"
								>
									{{ label(column, columnIndex) }}
								</slot>
							</span>
							<k-icon type="angle-up-down" class="k-table-column-icon" />
						</button>
						<slot
							v-else
							name="header"
							v-bind="{
								column,
								columnIndex,
								label: label(column, columnIndex)
							}"
						>
							{{ label(column, columnIndex) }}
						</slot>
					</th>

					<th
						v-if="hasOptions"
						data-mobile="true"
						class="k-table-options-column"
					></th>
				</tr>
			</thead>

			<k-draggable
				:list="values"
				:options="dragOptions"
				:handle="true"
				element="tbody"
				@change="onChange"
				@end="onSort"
			>
				<!-- Empty -->
				<tr v-if="rows.length === 0">
					<td :colspan="colspan" class="k-table-empty">
						{{ empty }}
					</td>
				</tr>

				<!-- Rows -->
				<template v-else>
					<tr
						v-for="(row, rowIndex) in values"
						:key="row.id ?? row._id ?? row.value ?? JSON.stringify(row)"
						:class="{
							'k-table-sortable-row': rowIsSortable(row)
						}"
						:data-selecting="selecting"
						:data-selectable="rowIsSelectable(row)"
						:data-id="row.id"
						:data-sortable="rowIsSortable(row)"
						:data-theme="row.theme"
					>
						<!-- Index & drag handle -->
						<td
							v-if="hasIndexColumn"
							data-mobile="true"
							class="k-table-index-column"
						>
							<slot
								name="index"
								v-bind="{
									row,
									rowIndex
								}"
							>
								<k-icon
									v-if="row.theme === 'skeleton'"
									class="k-table-index"
									type="loader"
								/>
								<div
									v-else-if="index !== false"
									class="k-table-index"
									v-text="index + rowIndex"
								/>
							</slot>

							<k-sort-handle
								v-if="rowIsSortable(row)"
								class="k-table-sort-handle"
							/>
						</td>

						<!-- Cell -->
						<k-table-cell
							v-for="(column, columnIndex) in columns"
							:id="columnIndex"
							:key="columnIndex"
							:column="column"
							:disabled="disabled"
							:field="fields[columnIndex]"
							:row="row"
							:mobile="column.mobile"
							:value="row[columnIndex]"
							:style="{ width: width(column.width) }"
							class="k-table-column"
							@click="
								onCell({
									row,
									rowIndex,
									column,
									columnIndex
								})
							"
							@input="
								onCellUpdate({
									columnIndex,
									rowIndex,
									value: $event
								})
							"
						/>

						<!-- Options -->
						<td
							v-if="hasOptions"
							data-mobile="true"
							class="k-table-options-column"
						>
							<template v-if="selecting">
								<label class="k-table-select-checkbox">
									<input
										:disabled="row.selectable === false"
										:type="selectmode === 'single' ? 'radio' : 'checkbox'"
										:checked="isSelected(row)"
										@change="onSelect(row)"
									/>
								</label>
							</template>

							<slot name="options" v-bind="{ row, rowIndex }">
								<k-options-dropdown
									v-if="!selecting"
									:options="row.options ?? options"
									:text="(row.options ?? options).length > 1"
									@option="onOption($event, row, rowIndex)"
								/>
							</slot>
						</td>
					</tr>
				</template>
			</k-draggable>
		</table>

		<k-pagination
			v-if="pagination"
			class="k-table-pagination"
			v-bind="pagination"
			@paginate="$emit('paginate', $event)"
		/>
	</div>
</template>

<script>
/**
 * A simple table component with columns and rows
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	inheritAttrs: false,
	props: {
		/**
		 * Configuration which columns to include:
		 * `name: { after, before, label, sorted, type, width }`,
		 * e.g. `{ title: { label: "title", type: "text" } }`
		 */
		columns: {
			type: Object,
			default: () => ({})
		},
		/**
		 * Whether table is disabled
		 */
		disabled: Boolean,
		/**
		 * Optional fields configuration that can be used as columns
		 * (used for our structure field)
		 */
		fields: {
			type: Object,
			default: () => ({})
		},
		/**
		 * Text to display when table has no rows
		 */
		empty: String,
		/**
		 * Index number for first row
		 */
		index: {
			type: [Number, Boolean],
			default: 1
		},
		/**
		 * Array of table rows
		 */
		rows: Array,
		/**
		 * What options to include in dropdown
		 */
		options: {
			default: () => [],
			type: [Array, Function]
		},
		/**
		 * Optional pagination settings
		 */
		pagination: [Object, Boolean],
		responsive: {
			type: Boolean,
			default: true
		},
		/**
		 * Whether the table is in select mode
		 * @since 5.0.0
		 * @values "single", "multiple", false
		 */
		selecting: Boolean,
		/**
		 * Selected items
		 * @since 6.0.0
		 */
		selected: {
			type: Array,
			default: () => []
		},
		/**
		 * @since 6.0.0
		 * @values "single", "multiple"
		 */
		selectmode: {
			type: String,
			default: "multiple"
		},
		/**
		 * Whether table is sortable
		 */
		sortable: Boolean
	},
	emits: [
		"cell",
		"change",
		"header",
		"input",
		"option",
		"paginate",
		"select",
		"sort"
	],
	data() {
		return {
			values: this.rows
		};
	},
	computed: {
		/**
		 * Number of all columns including index and options
		 * @returns {number}
		 */
		colspan() {
			let span = this.columnsCount;

			if (this.hasIndexColumn) {
				span++;
			}

			if (this.hasOptions) {
				span++;
			}

			return span;
		},
		/**
		 * Number of columns
		 * @returns {number}
		 */
		columnsCount() {
			return this.$helper.object.length(this.columns);
		},
		/**
		 * A sorted column replaces the manual order,
		 * so rows can only be dragged while no column is sorted
		 * @returns {boolean}
		 */
		draggable() {
			return (
				this.sortable === true &&
				Object.values(this.columns).some(this.isSorted) === false
			);
		},
		/**
		 * Config options for `k-draggable`
		 * @returns {Object}
		 */
		dragOptions() {
			return {
				disabled: this.draggable === false || this.rows.length === 0,
				draggable: ".k-table-sortable-row",
				fallbackClass: "k-table-row-fallback",
				ghostClass: "k-table-row-ghost"
			};
		},
		/**
		 * Whether to show index column
		 * @returns {bool}
		 */
		hasIndexColumn() {
			return this.sortable || this.index !== false;
		},
		/**
		 * Whether to show options column
		 * @returns {bool}
		 */
		hasOptions() {
			return (
				this.selecting !== false ||
				this.$slots.options ||
				this.options?.length > 0 ||
				Object.values(this.values).filter((row) => row?.options).length > 0
			);
		},
		/**
		 * Dynamic width for the index column based on the highest visible index
		 * @returns {string|null}
		 */
		indexWidth() {
			if (this.hasIndexColumn === false) {
				return null;
			}

			if (this.index === false) {
				return "1ch";
			}

			const length = Math.max(this.values?.length ?? 0, 1);
			const start = this.index;
			const end = start + length - 1;
			const digits = String(Math.max(start, end)).length;
			return `${digits}ch`;
		}
	},
	watch: {
		rows() {
			this.values = this.rows;
		}
	},
	methods: {
		/**
		 * Returns the `aria-sort` value for a sorted column
		 * @param {Object} column
		 * @returns {string|undefined}
		 */
		ariaSort(column) {
			return { asc: "ascending", desc: "descending" }[column.sorted];
		},
		findSelectedIndex(row) {
			return this.selected.findIndex(
				(selected) => selected === (row._id ?? row.uuid ?? row.id)
			);
		},
		/**
		 * Checks if specific column is fully empty
		 * @param {number} columnIndex
		 * @returns {bool}
		 */
		isColumnEmpty(columnIndex) {
			return (
				this.rows.filter(
					(row) => this.$helper.object.isEmpty(row[columnIndex]) === false
				).length === 0
			);
		},
		isSelected(row) {
			return this.findSelectedIndex(row) !== -1;
		},
		/**
		 * Whether the column header sorts the rows
		 * @param {Object} column
		 * @returns {boolean}
		 */
		isSortable(column) {
			return ["asc", "desc", false].includes(column.sorted);
		},
		/**
		 * Whether the rows are sorted by the column
		 * @param {Object} column
		 * @returns {boolean}
		 */
		isSorted(column) {
			return ["asc", "desc"].includes(column.sorted);
		},
		/**
		 * Returns label for a column
		 * @param {Object} column
		 * @param {number} columnIndex
		 * @returns {string}
		 */
		label(column, columnIndex) {
			return column.label ?? this.$helper.string.ucfirst(columnIndex);
		},
		/**
		 * When the table has been sorted,
		 * emit changed item with event details
		 */
		onChange(event) {
			this.$emit("change", event);
		},
		/**
		 * When a table cell is clicked
		 * @param {mixed} params
		 */
		onCell(params) {
			this.$emit("cell", params);
		},
		/**
		 * When a cell updates (via inline editing)
		 * @param {Object} object with column index, row index and new value
		 */
		onCellUpdate({ columnIndex, rowIndex, value }) {
			this.values[rowIndex][columnIndex] = value;
			this.$emit("input", this.values);
		},
		/**
		 * When a header cell is clicked
		 * @param {mixed} params
		 */
		onHeader(params) {
			this.$emit("header", params);
		},
		/**
		 * When an option from the dropdown is engaged
		 * @param {string} option
		 * @param {Object} row
		 * @param {number} rowIndex
		 */
		onOption(option, row, rowIndex) {
			this.$emit("option", option, row, rowIndex);
		},
		onSelect(row) {
			if (this.selectmode === "single") {
				return this.$emit("select", [row._id ?? row.uuid ?? row.id]);
			}

			const index = this.findSelectedIndex(row);

			if (index !== -1) {
				return this.$emit("select", this.selected.toSpliced(index, 1));
			}

			return this.$emit("select", [
				...this.selected,
				row._id ?? row.uuid ?? row.id
			]);
		},
		/**
		 * When the table has been sorted,
		 * emit all items in new order
		 */
		onSort() {
			this.$emit("input", this.values);
			this.$emit("sort", this.values);
		},
		rowIsSelectable(row) {
			return this.selecting === true && row.selectable !== false;
		},
		rowIsSortable(row) {
			return (
				this.draggable === true &&
				this.selecting === false &&
				row.sortable !== false
			);
		},
		/**
		 * Returns width styling based on column fraction
		 * @param {string} fraction
		 */
		width(fraction) {
			if (typeof fraction !== "string") {
				return "auto";
			}

			if (fraction.includes("/") === false) {
				return fraction;
			}

			return this.$helper.ratio(fraction, "auto", false);
		}
	}
};
</script>

<style>
:root {
	--table-cell-padding: var(--spacing-3);
	--table-color-back: light-dark(var(--color-white), var(--color-gray-850));
	--table-color-border: light-dark(rgba(0, 0, 0, 0.08), rgba(0, 0, 0, 0.375));
	--table-color-hover: light-dark(var(--color-gray-100), rgba(0, 0, 0, 0.1));
	--table-color-th-back: light-dark(
		var(--color-gray-100),
		var(--color-gray-800)
	);
	--table-color-th-text: var(--color-text-dimmed);
	--table-row-height: var(--input-height);
}

/* Table Layout */
.k-table {
	position: relative;
	isolation: isolate;
	background: var(--table-color-back);
	box-shadow: var(--shadow);
	border-radius: var(--rounded);
}

.k-table table {
	table-layout: fixed;
}

/* All Cells */
.k-table th,
.k-table td {
	padding-inline: var(--table-cell-padding);
	height: var(--table-row-height);
	overflow: hidden;
	text-overflow: ellipsis;
	width: 100%;
	border-inline-end: 1px solid var(--table-color-border);
	line-height: 1.25;
}
.k-table tr > *:last-child {
	border-inline-end: 0;
}

.k-table th,
.k-table tr:not(:last-child) td {
	border-block-end: 1px solid var(--table-color-border);
}

/* Text aligment */
.k-table :where(td, th)[data-align] {
	text-align: var(--align);
}

/* TH */
.k-table th {
	padding-inline: var(--table-cell-padding);
	font-family: var(--font-mono);
	font-size: var(--text-xs);
	color: var(--table-color-th-text);
	background: var(--table-color-th-back);
}
.k-table th[data-has-button="true"] {
	padding: 0;
}
.k-table th button {
	padding-inline: var(--table-cell-padding);
	height: 100%;
	width: 100%;
	border-radius: var(--rounded);
	text-align: start;
}
.k-table th button:focus-visible {
	outline-offset: -2px;
}
.k-table th[data-has-button="true"] button {
	display: flex;
	align-items: center;
	gap: var(--spacing-1);
}
.k-table th[data-has-button="true"][data-align] button {
	justify-content: var(--align);
}
/* the icon goes first, so the label lines up with right-aligned values */
.k-table th[data-has-button="true"][data-align="right"] button {
	flex-direction: row-reverse;
}
.k-table-column-label {
	min-width: 0;
	overflow: hidden;
	text-overflow: ellipsis;
}
.k-table th[aria-sort] {
	color: var(--color-text);
}
/* both chevrons stay dimmed until the sort direction darkens one */
.k-table-column-icon {
	--icon-size: var(--text-md);
	--table-sort-dimmed: rgba(0, 0, 0, 0.4);
	mask-image: linear-gradient(
		var(--table-sort-dimmed),
		var(--table-sort-dimmed)
	);
}
.k-table th[aria-sort="ascending"] .k-table-column-icon {
	mask-image: linear-gradient(#000 50%, var(--table-sort-dimmed) 50%);
}
.k-table th[aria-sort="descending"] .k-table-column-icon {
	mask-image: linear-gradient(var(--table-sort-dimmed) 50%, #000 50%);
}

/* Table Header */
.k-table thead th:first-child {
	border-start-start-radius: var(--rounded);
}
.k-table thead th:last-child {
	border-start-end-radius: var(--rounded);
}

/* Sticky Header */
.k-table thead th {
	position: sticky;
	top: var(--header-sticky-offset);
	inset-inline: 0;
	z-index: 2;
}

/* Table Body */
.k-table tbody tr td {
	background: var(--table-color-back);
}
.k-table tbody tr:is(:hover, :has(:focus-visible)) td {
	background: var(--table-color-hover);
}

/* Header cells in the body */
.k-table tbody th {
	width: auto;
	white-space: nowrap;
	overflow: visible;
	border-radius: 0;
}
.k-table tbody tr:first-child th {
	border-start-start-radius: var(--rounded);
}
.k-table tbody tr:last-child th {
	border-end-start-radius: var(--rounded);
	border-block-end: 0;
}

/* Sortable tables */
.k-table-row-ghost {
	position: relative;
	z-index: 1;
	background: var(--table-color-back);
	outline: var(--outline);
	border-radius: var(--rounded);
	margin-bottom: 2px;
	cursor: grabbing;
}
.k-table-row-fallback {
	opacity: 0 !important;
}

/* Table Index */
.k-table .k-table-index-column {
	width: max(
		var(--table-row-height),
		calc(var(--table-index-width, 1ch) + (2 * var(--table-cell-padding)))
	);
	text-align: center;
}
.k-table .k-table-index {
	font-size: var(--text-xs);
	color: var(--color-text-dimmed);
	line-height: 1.1em;
}
.k-table .k-table-index-column:has(.k-table-index-checkbox) {
	padding: 0;
}

/* Table Index with sort handle */
.k-table tr[data-sortable="true"] .k-table-index-column {
	position: relative;
}
.k-table tr[data-sortable="true"] .k-table-index-column .k-sort-handle {
	--button-width: auto;
	--button-height: auto;
	position: absolute;
	inset: 0;
	outline-offset: -2px;
	opacity: 0;
}
.k-table
	tr[data-sortable="true"]:is(:hover, :has(.k-sort-handle:focus-visible))
	.k-table-index-column
	.k-table-index {
	opacity: 0;
}
.k-table
	tr[data-sortable="true"]:is(:hover, :has(.k-sort-handle:focus-visible))
	.k-table-index-column
	.k-sort-handle,
.k-table
	tr[data-sortable="true"]
	.k-table-index-column
	.k-sort-handle:only-child {
	opacity: 1;
}

/* Selectable rows */
.k-table
	tr[data-selectable="true"]:has(.k-table-select-checkbox input:checked) {
	--table-color-back: light-dark(var(--color-blue-250), var(--color-blue-800));
	--table-color-hover: var(--table-color-back);
}
.k-table .k-table-select-checkbox {
	height: var(--table-row-height);
	display: grid;
	place-items: center;
}

/* Table Options */
.k-table .k-table-options-column {
	padding: 0;
	width: var(--table-row-height);
	text-align: center;
}
.k-table td.k-table-options-column {
	position: relative;
}
.k-table .k-table-options-column .k-options-dropdown-toggle {
	--button-width: auto;
	--button-height: auto;
	position: absolute;
	inset: 0;
	outline-offset: -2px;
}

/* Theme: skeleton */
.k-table tr[data-theme="skeleton"] .k-table-column::after {
	content: "";
	display: block;
	height: 0.75em;
	margin-inline: var(--table-cell-padding);
	border-radius: var(--rounded-sm);
	background: light-dark(var(--color-gray-250), var(--color-gray-800));
}

/* Empty */
.k-table-empty {
	color: var(--color-text-dimmed);
	font-size: var(--text-sm);
}

/* Disabled */
.k-table[aria-disabled="true"] {
	--table-color-back: transparent;
	--table-color-border: var(--color-border);
	--table-color-hover: transparent;
	--table-color-th-back: transparent;
	border: 1px solid var(--table-color-border);
	box-shadow: none;
}
.k-table[aria-disabled="true"] thead th {
	position: static;
}

/* Mobile */
@container (max-width: 40rem) {
	.k-table[data-responsive="true"] {
		overflow-x: auto;
	}
	.k-table[data-responsive="true"] thead th {
		position: static;
	}

	/** Make sure that the option toggle does not create huge row heights **/
	.k-table[data-responsive="true"] .k-options-dropdown-toggle {
		aspect-ratio: auto !important;
	}

	/**	Reset any custom column widths **/
	.k-table[data-responsive="true"]
		:where(th, td):not(
			.k-table-index-column,
			.k-table-options-column,
			[data-column-id="image"],
			[data-column-id="flag"]
		) {
		width: auto !important;
	}

	.k-table[data-responsive="true"] :where(th, td):not([data-mobile="true"]) {
		display: none;
	}
}

/* Pagination */
.k-table-pagination {
	border-top: 1px solid var(--table-color-border);
	height: var(--table-row-height);
	background: var(--table-color-th-back);
	display: flex;
	justify-content: center;
	border-end-start-radius: var(--rounded);
	border-end-end-radius: var(--rounded);
}
.k-table-pagination > .k-button {
	--button-color-back: transparent;
	border-left: 0 !important;
}
</style>
