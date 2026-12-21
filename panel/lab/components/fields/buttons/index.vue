<template>
	<k-lab-examples class="k-lab-field-examples">
		<k-lab-example label="Default">
			<k-buttons-field :buttons="buttons" label="Buttons" name="buttons" />
		</k-lab-example>

		<k-lab-example label="Help">
			<k-buttons-field
				:buttons="buttons"
				help="This is some help text"
				label="Buttons"
			/>
		</k-lab-example>

		<k-lab-example label="Themes">
			<k-buttons-field :buttons="themed" label="Buttons" />
		</k-lab-example>

		<k-lab-example label="Disabled button">
			<k-buttons-field :buttons="disabled" label="Buttons" />
		</k-lab-example>

		<k-lab-example label="Empty">
			<k-buttons-field label="Buttons" />
		</k-lab-example>
	</k-lab-examples>
</template>

<script>
export default {
	computed: {
		buttons() {
			return [
				{ icon: "edit", link: "/lab", text: "Edit" },
				{ icon: "copy", link: "/lab", text: "Duplicate" }
			];
		},
		disabled() {
			return [
				{ icon: "edit", link: "/lab", text: "Edit" },
				{ disabled: true, icon: "trash", text: "Delete" }
			];
		},
		themed() {
			return [
				{ icon: "check", link: "/lab", text: "Publish", theme: "positive" },
				{ icon: "trash", link: "/lab", text: "Delete", theme: "negative" }
			];
		}
	}
};
</script>
