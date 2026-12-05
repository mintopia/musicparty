#!/usr/bin/env bash
# Decide whether an earlier CI run already proved this exact tree.
# Reads: GITHUB_REPOSITORY, GITHUB_RUN_ID, GITHUB_SHA, GITHUB_EVENT_NAME, PR_HEAD_SHA, GH_TOKEN.
# Writes reuse, run_id, source_sha and tree to $GITHUB_OUTPUT (stdout when unset).
set -euo pipefail

out="${GITHUB_OUTPUT:-/dev/stdout}"
wait_limit="${WAIT_LIMIT_SECONDS:-2400}"
poll="${POLL_SECONDS:-30}"

tree=$(git rev-parse "${GITHUB_SHA}^{tree}")
echo "Current commit ${GITHUB_SHA} has tree ${tree}"

candidates=()
if [ "$GITHUB_EVENT_NAME" = "pull_request" ]; then
  head_tree=$(git rev-parse "${PR_HEAD_SHA}^{tree}" 2>/dev/null || true)
  if [ "$head_tree" = "$tree" ]; then
    candidates+=("$PR_HEAD_SHA")
  else
    echo "Merge ref tree differs from PR head tree; nothing to reuse"
  fi
else
  candidates+=("$GITHUB_SHA")
  for parent in "${GITHUB_SHA}^1" "${GITHUB_SHA}^2"; do
    if sha=$(git rev-parse --verify --quiet "${parent}^{commit}"); then
      candidates+=("$sha")
    fi
  done
fi

finish() {
  {
    echo "reuse=$1"
    echo "run_id=${2:-}"
    echo "source_sha=${3:-}"
    echo "tree=${tree}"
  } >> "$out"
  exit 0
}

# Each element: "<run id> <status> <conclusion> <sha>", push runs only. Pull
# request runs test the merge ref, whose tree is not recorded on the run.
runs=()
for sha in "${candidates[@]}"; do
  cand_tree=$(git rev-parse "${sha}^{tree}" 2>/dev/null || true)
  if [ "$cand_tree" != "$tree" ]; then
    echo "Skipping ${sha}: tree ${cand_tree:-unknown} differs"
    continue
  fi
  while read -r line; do
    if [ -n "$line" ]; then
      runs+=("$line ${sha}")
    fi
  done < <(gh api "repos/${GITHUB_REPOSITORY}/actions/workflows/ci.yml/runs?head_sha=${sha}&per_page=100" \
    --jq ".workflow_runs[] | select(.event == \"push\" and .id != ${GITHUB_RUN_ID}) | \"\(.id) \(.status) \(.conclusion // \"none\")\"")
done

for r in "${runs[@]}"; do
  read -r id status conclusion sha <<<"$r"
  if [ "$status" = "completed" ] && [ "$conclusion" = "success" ]; then
    echo "Reusing successful run ${id} on commit ${sha} (identical tree ${tree})"
    finish true "$id" "$sha"
  fi
done

# Wait only for older runs, so two runs started together cannot wait on each other.
for r in "${runs[@]}"; do
  read -r id status _ sha <<<"$r"
  if [ "$status" = "completed" ] || [ "$id" -ge "$GITHUB_RUN_ID" ]; then
    continue
  fi
  echo "Waiting up to ${wait_limit}s for run ${id} on commit ${sha} (identical tree ${tree})"
  deadline=$((SECONDS + wait_limit))
  conclusion=none
  while [ "$SECONDS" -lt "$deadline" ]; do
    read -r status conclusion < <(gh api "repos/${GITHUB_REPOSITORY}/actions/runs/${id}" --jq '"\(.status) \(.conclusion // "none")"')
    if [ "$status" = "completed" ]; then
      break
    fi
    sleep "$poll"
  done
  if [ "$status" = "completed" ] && [ "$conclusion" = "success" ]; then
    echo "Run ${id} succeeded; reusing it"
    finish true "$id" "$sha"
  fi
  echo "Run ${id} ended as ${status}/${conclusion}; not reusing it"
done

echo "No reusable CI run found; running everything"
finish false
