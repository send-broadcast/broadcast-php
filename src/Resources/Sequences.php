<?php

declare(strict_types=1);

namespace Broadcast\Resources;

final class Sequences extends BaseResource
{
    /** @param array<string,mixed> $params */
    public function list(array $params = []): mixed
    {
        return $this->httpGet('/api/v1/sequences', $params);
    }

    /**
     * `$includeSteps` adds the step summaries; `$version` (`live` or `draft`,
     * Broadcast 3.14+) picks which steps. Default: the draft when one exists.
     */
    public function get(string|int $id, bool $includeSteps = false, ?string $version = null): mixed
    {
        $query = $includeSteps ? ['include_steps' => true] : [];

        return $this->httpGet("/api/v1/sequences/{$id}", $query + self::versionQuery($version));
    }

    /**
     * The client nests the attributes under `sequence`, because the API reads them with
     * `params.require(:sequence)` and Rails drops keys that are not model columns
     * (such as non-column attributes) from a flat body without an error. A body that already has `sequence` is sent as is.
     *
     * @param array<string,mixed> $attrs
     */
    public function create(array $attrs): mixed
    {
        return $this->httpPost('/api/v1/sequences', self::wrap('sequence', $attrs));
    }

    /**
     * The client nests the attributes under `sequence`, because the API reads them with
     * `params.require(:sequence)` and Rails drops keys that are not model columns
     * (such as non-column attributes) from a flat body without an error. A body that already has `sequence` is sent as is.
     *
     * @param array<string,mixed> $attrs
     */
    public function update(string|int $id, array $attrs): mixed
    {
        return $this->httpPatch("/api/v1/sequences/{$id}", self::wrap('sequence', $attrs));
    }

    public function delete(string|int $id): mixed
    {
        return $this->httpDelete("/api/v1/sequences/{$id}");
    }

    // --- Subscriber enrollment ---
    //
    // Both nest the attributes under `subscriber`, because the API reads them
    // with `params.require(:subscriber)`. Sent flat, the server answers 400.

    /**
     * Enrolls a subscriber. Pass `['email' => ..., 'first_name' => ..., 'last_name' => ...]`;
     * the client wraps it in `subscriber`. An array that already has `subscriber` is sent as is.
     *
     * @param array<string,mixed> $attrs
     */
    public function addSubscriber(string|int $sequenceId, array $attrs): mixed
    {
        $body = self::wrap('subscriber', $attrs);

        return $this->httpPost("/api/v1/sequences/{$sequenceId}/add_subscriber", $body);
    }

    public function removeSubscriber(string|int $sequenceId, string $email): mixed
    {
        // The verb and the path stay on one line: Broadcast's CI reads this file line by line to
        // check that the SDK has every API operation (bin/rails openapi:coverage_check).
        $body = ['subscriber' => ['email' => $email]];

        return $this->httpDelete("/api/v1/sequences/{$sequenceId}/remove_subscriber", $body);
    }

    /**
     * The filters (Broadcast 3.13+) are sent only when given: `status` (active,
     * completed, paused, busy, error, removed), `stepId` (sent as `step_id`) and
     * `waitingForRoom` (sent as `waiting_for_room=true|false`).
     */
    public function listSubscribers(
        string|int $sequenceId,
        int $page = 1,
        ?string $status = null,
        string|int|null $stepId = null,
        ?bool $waitingForRoom = null,
    ): mixed {
        $query = ['page' => $page];
        if ($status !== null) {
            $query['status'] = $status;
        }
        if ($stepId !== null) {
            $query['step_id'] = $stepId;
        }
        if ($waitingForRoom !== null) {
            $query['waiting_for_room'] = $waitingForRoom;
        }

        return $this->httpGet("/api/v1/sequences/{$sequenceId}/list_subscribers", $query);
    }

    /** Why subscribers do or do not get the sequence email, in one read (Broadcast 3.13+). */
    public function diagnostics(string|int $sequenceId): mixed
    {
        return $this->httpGet("/api/v1/sequences/{$sequenceId}/diagnostics");
    }

    // --- Draft and live versions (Broadcast 3.14+) ---
    //
    // While subscribers are on a sequence's steps (`live` in the sequence JSON),
    // step creates, updates, deletes and moves go to an unpublished draft (the
    // response has the warning `saved_to_draft`), and subscribers keep following
    // the published steps until `publish`.

    /**
     * The draft: what publishing it changes (added, changed, removed and moved
     * public step ids), the removed steps with subscribers and the step they move
     * to, and the errors that stop a publish (`publishable`). Read-only;
     * `has_draft` is false when there is no draft.
     */
    public function draft(string|int $sequenceId): mixed
    {
        return $this->httpGet("/api/v1/sequences/{$sequenceId}/draft");
    }

    /**
     * Makes the draft the live version. Step ids stay the same; subscribers on a
     * removed step move to the next step that survives. Cannot be undone: read
     * `draft` first. Throws ValidationError (422) when there is no draft or it is
     * not valid (`errors[].code`: no_draft, entry_point_count, missing_parent,
     * missing_branches, invalid_step); nothing is changed then.
     */
    public function publish(string|int $sequenceId): mixed
    {
        return $this->httpPost("/api/v1/sequences/{$sequenceId}/publish");
    }

    /** Deletes the draft; the published steps stay. ValidationError (422, code no_draft) with no draft. */
    public function discardDraft(string|int $sequenceId): mixed
    {
        return $this->httpDelete("/api/v1/sequences/{$sequenceId}/draft");
    }

    // --- Steps ---
    //
    // Steps hang off the sequences resource rather than a top-level one,
    // matching the nested routes.

    /** `$version` (Broadcast 3.14+): `live` or `draft`. Step ids are public ids in both versions. */
    public function listSteps(string|int $sequenceId, ?string $version = null): mixed
    {
        return $this->httpGet("/api/v1/sequences/{$sequenceId}/steps", self::versionQuery($version));
    }

    public function getStep(string|int $sequenceId, string|int $stepId, ?string $version = null): mixed
    {
        return $this->httpGet("/api/v1/sequences/{$sequenceId}/steps/{$stepId}", self::versionQuery($version));
    }

    /**
     * The client nests the attributes under `sequence_step`, because the API reads them with
     * `params.require(:sequence_step)` and Rails drops keys that are not model columns
     * (such as `taggify_list`) from a flat body without an error. A body that already has `sequence_step` is sent as is.
     *
     * @param array<string,mixed> $attrs
     */
    public function createStep(string|int $sequenceId, array $attrs): mixed
    {
        return $this->httpPost("/api/v1/sequences/{$sequenceId}/steps", self::wrap('sequence_step', $attrs));
    }

    /**
     * The client nests the attributes under `sequence_step`, because the API reads them with
     * `params.require(:sequence_step)` and Rails drops keys that are not model columns
     * (such as `taggify_list`) from a flat body without an error. A body that already has `sequence_step` is sent as is.
     *
     * @param array<string,mixed> $attrs
     */
    public function updateStep(string|int $sequenceId, string|int $stepId, array $attrs): mixed
    {
        return $this->httpPatch("/api/v1/sequences/{$sequenceId}/steps/{$stepId}", self::wrap('sequence_step', $attrs));
    }

    /** Reorders a step to sit directly after $underId. */
    public function moveStep(string|int $sequenceId, string|int $stepId, string|int $underId): mixed
    {
        return $this->httpPost("/api/v1/sequences/{$sequenceId}/steps/{$stepId}/move", ['under_id' => $underId]);
    }

    public function deleteStep(string|int $sequenceId, string|int $stepId): mixed
    {
        return $this->httpDelete("/api/v1/sequences/{$sequenceId}/steps/{$stepId}");
    }

    /**
     * `version` (`live` or `draft`), sent only when given.
     *
     * @return array<string,string>
     */
    private static function versionQuery(?string $version): array
    {
        return $version === null ? [] : ['version' => $version];
    }
}
