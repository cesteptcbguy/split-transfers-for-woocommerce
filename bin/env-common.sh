# Shared helpers for the dev environment scripts. Sourced, not executed.

# Name of the running wp-env CLI container for this project.
# wp-env names containers after the local project folder, not the plugin slug.
cli_container() {
	docker ps --format '{{.Names}}' | grep -E '^wp-env-split-transfers-for-woocommerce-[0-9a-f]+-cli-1$' | head -n 1
}

# Run a shell snippet in the wp-env CLI container, in the WordPress root.
#   wp_exec "VAR1 VAR2" 'wp config set X "$VAR1" ...'
# Variables listed in the first argument must be exported; they are passed with `docker exec -e NAME`,
# so secret values never appear on a host command line or in output. (`wp-env run` echoes the whole
# command it runs, which is why it isn't used for anything that carries a secret.)
wp_exec() {
	local names=$1 snippet=$2 container name
	local args=()
	container=$(cli_container)
	if [ -z "$container" ]; then
		echo "error: the wp-env CLI container isn't running." >&2
		return 1
	fi
	for name in $names; do
		args+=(-e "$name")
	done
	docker exec ${args[@]+"${args[@]}"} -w /var/www/html "$container" sh -c "$snippet"
}

# Read KEY from a KEY=VALUE file without executing it. Strips one pair of quotes and trailing spaces.
read_env_var() {
	local file=$1 key=$2
	sed -n "s/^[[:space:]]*${key}[[:space:]]*=[[:space:]]*//p" "$file" | tail -n 1 |
		sed -e 's/[[:space:]]*$//' -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"
}
