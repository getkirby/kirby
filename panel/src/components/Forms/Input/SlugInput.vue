<template>
	<k-string-input
		v-bind="$props"
		:class="['k-slug-input', $attrs.class]"
		:spellcheck="false"
		:style="$attrs.style"
		:value="slug"
		autocomplete="off"
		@blur="onBlur"
		@input="onInput"
	/>
</template>

<script>
import StringInput, { props as StringInputProps } from "./StringInput.vue";

export const props = {
	mixins: [StringInputProps],
	props: {
		// unset unused props
		autocomplete: null,
		spellcheck: null,

		/**
		 * Allow only specific characters for slug generation
		 */
		allow: {
			type: String,
			default: ""
		},
		/**
		 * Values of other form inputs available for slug generation
		 */
		formData: {
			type: Object,
			default: () => ({})
		},
		/**
		 * Name of the input to generate the slug from
		 */
		sync: {
			type: String
		}
	}
};

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	extends: StringInput,
	mixins: [props],
	emits: ["input"],
	data() {
		return {
			slug: "",
			slugs: this.$helper.object.isEmpty(this.$panel.language.rules)
				? this.$panel.system.slugs
				: this.$panel.language.rules,
			syncValue: null
		};
	},
	watch: {
		formData: {
			handler(newValue) {
				if (this.disabled) {
					return false;
				}

				if (!this.sync || newValue[this.sync] === undefined) {
					return false;
				}

				if (newValue[this.sync] == this.syncValue) {
					return false;
				}

				this.syncValue = newValue[this.sync];
				this.update(this.sluggify(this.syncValue));
			},
			deep: true
		},
		value(newValue) {
			newValue ??= "";

			// ignore the input's own slug coming back as value
			if (newValue === this.slug) {
				return;
			}

			this.slug = this.sluggify(newValue);

			if (this.slug !== newValue) {
				this.$emit("input", this.slug);
			}
		}
	},
	created() {
		// don't emit on mount, it would create unsaved changes
		// and sync would replace a custom slug
		this.slug = this.sluggify(this.value);
		this.syncValue = this.formData[this.sync];
	},
	methods: {
		onBlur() {
			// trim what was kept at the end while typing
			const slug = this.sluggify(this.slug);

			if (slug !== this.slug) {
				this.update(slug);
			}
		},
		onInput(value) {
			// don't trim while typing, otherwise separators and
			// allowed characters could never be typed at the end
			const slug = this.sluggify(value, false);

			// Vue skips the DOM update when the slug didn't change,
			// e.g. when a typed character was stripped entirely
			this.$el.value = slug;
			this.update(slug);
		},
		sluggify(value, trim = true) {
			return this.$helper.slug(
				value,
				[this.slugs, this.$panel.system.ascii],
				this.allow,
				"-",
				trim
			);
		},
		update(slug) {
			this.slug = slug;
			this.$emit("input", slug);
		}
	}
};
</script>
