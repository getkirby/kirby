<script>
import Tree from "./Tree.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 */
export default {
	name: "k-page-tree",
	extends: Tree,
	inheritAttrs: false,
	props: {
		current: {
			type: String
		},
		/**
		 * Number of pages to load per branch at once
		 * @since 7.0.0
		 */
		limit: {
			type: Number
		},
		move: {
			type: String
		},
		root: {
			default: true,
			type: Boolean
		}
	},
	emits: ["select"],
	data() {
		return {
			state: []
		};
	},
	async mounted() {
		if (this.items) {
			this.state = this.items;
		} else {
			// temporarily add an item to show loading spinner
			this.state = [{ icon: "loader" }];

			// load top-level items (e.g. only site)
			const { items } = await this.load(null);
			await this.open(items[0]);

			// if root is disabled, show the first level of children
			if (this.root === true) {
				this.state = items;
			} else {
				this.owner = items[0];
				this.state = items[0].children;
			}

			// open current recursively, but only trigger from top-level PageTree
			if (this.current) {
				this.preselect(this.current);
			}
		}
	},
	methods: {
		findItem(id) {
			return this.state.find((item) => this.isItem(item, id));
		},
		isItem(item, target) {
			return (
				item.value === target || item.uuid === target || item.id === target
			);
		},
		async load(path, page) {
			return await this.$panel.get("site/tree", {
				query: {
					current: this.current ?? null,
					limit: this.limit ?? null,
					move: this.move ?? null,
					page: page ?? null,
					parent: path
				}
			});
		},
		/**
		 * Loads the next page of the item's children
		 * @since 7.0.0
		 */
		async more(item) {
			item.loading = true;

			const { items, pagination } = await this.load(
				item.path,
				item.pagination.page + 1
			);

			item.children.push(...items);
			item.pagination = pagination;
			item.loading = false;
		},
		async open(item) {
			if (!item) {
				return;
			}

			if (item.hasChildren === false) {
				return false;
			}

			item.loading = true;

			// children have not been loaded yet
			if (typeof item.children === "string") {
				const { items, pagination } = await this.load(item.children);
				item.path = item.children;
				item.children = items;
				item.pagination = pagination;
			}

			item.open = true;
			item.loading = false;
		},
		async preselect(page) {
			// skip the parents API call
			// if the page is already in the loaded items
			const existing = this.findItem(page);

			if (existing) {
				this.$emit("select", existing);
				return;
			}

			// get array of parent uuids/ids
			const response = await this.$panel.get("site/tree/parents", {
				query: {
					page,
					root: this.root
				}
			});

			const parents = response.data;
			let tree = this;

			// go through all parents, try to find the matching item,
			// open it and pass forward the pointer to that tree component
			for (let index = 0; index < parents.length; index++) {
				const value = parents[index];
				const item = tree.findItem(value);

				if (!item) {
					return;
				}

				await this.open(item);

				if (!tree.$refs[value]?.[0]) {
					return;
				}

				tree = tree.$refs[value][0];
			}

			// find current page in deepest tree and trigger select listeners
			const item = tree.findItem(page);

			if (item) {
				this.$emit("select", item);
			}
		}
	}
};
</script>
