<?php

declare(strict_types=1);

namespace Broadcast\Tests;

/**
 * Wire-shape parity with broadcast-ruby, operation by operation.
 *
 * Every assertion is method + path + body, because those are what the API sees.
 * The .json suffixes on subscribers/segments/transactionals are not cosmetic —
 * they are what the Ruby gem sends, and the coverage report matches on path.
 */
final class ResourcesTest extends TestCase
{
    // --- Discovery ----------------------------------------------------------

    public function testDiscoveryEndpoints(): void
    {
        $client = $this->client();

        $client->discovery->whoami();
        self::assertSame('/api/v1/whoami', $this->http->last()['path']);

        $client->discovery->status();
        self::assertSame('/api/v1/status', $this->http->last()['path']);

        $client->discovery->prime();
        self::assertSame('/api/v1/prime', $this->http->last()['path']);
    }

    public function testClientLevelShims(): void
    {
        $client = $this->client();
        $client->whoami();
        self::assertSame('/api/v1/whoami', $this->http->last()['path']);
        $client->status();
        self::assertSame('/api/v1/status', $this->http->last()['path']);
        $client->prime();
        self::assertSame('/api/v1/prime', $this->http->last()['path']);
        $client->channels();
        self::assertSame('/api/v1/channels', $this->http->last()['path']);
        $client->channelHealth();
        self::assertSame('/api/v1/channel_health', $this->http->last()['path']);
    }

    /** Broadcast 3.13: what is wrong in the channel. */
    public function testChannelHealth(): void
    {
        $client = $this->client();
        $client->discovery->channelHealth();
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/channel_health', $this->http->last()['path']);
    }

    /** Broadcast 3.1: every channel for an admin token, its own for a channel token. */
    public function testChannelsListsTheChannelsTheTokenCanReach(): void
    {
        $client = $this->client();
        $client->discovery->channels();
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/channels', $this->http->last()['path']);
    }

    // --- Subscribers --------------------------------------------------------

    public function testSubscribersListAndFind(): void
    {
        $client = $this->client();

        $client->subscribers->list(['page' => 2, 'tags' => ['vip']]);
        self::assertSame('/api/v1/subscribers.json', $this->http->last()['path']);
        self::assertSame(['vip'], $this->http->last()['query']['tags']);

        $client->subscribers->find('a@b.com');
        self::assertSame('/api/v1/subscribers/find.json', $this->http->last()['path']);
        self::assertSame('a@b.com', $this->http->last()['query']['email']);
    }

    /** Broadcast 3.14: a subscriber's engagement history, by email or id. */
    public function testSubscribersEngagement(): void
    {
        $client = $this->client();
        $client->subscribers->engagement(email: 'a@b.com');
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/subscribers/engagement', $this->http->last()['path']);
        self::assertSame(['email' => 'a@b.com'], $this->http->last()['query']);

        $client->subscribers->engagement(id: 7, type: 'clicked', page: 2);
        self::assertSame(['id' => '7', 'type' => 'clicked', 'page' => '2'], $this->http->last()['query']);

        $this->expectException(\InvalidArgumentException::class);
        $client->subscribers->engagement();
    }

    public function testSubscribersCreateWrapsUnderSubscriber(): void
    {
        $client = $this->client();
        $client->subscribers->create(['email' => 'a@b.com', 'first_name' => 'Ada']);

        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame(
            ['subscriber' => ['email' => 'a@b.com', 'first_name' => 'Ada']],
            $this->http->last()['body']
        );
    }

    public function testSubscribersCreateKeepsUnsubscribedAtInsideSubscriber(): void
    {
        $client = $this->client();
        $client->subscribers->create(['email' => 'gone@b.com', 'unsubscribed_at' => '2025-03-14T09:30:00Z']);

        self::assertSame(
            ['subscriber' => ['email' => 'gone@b.com', 'unsubscribed_at' => '2025-03-14T09:30:00Z']],
            $this->http->last()['body']
        );
    }

    public function testSubscribersCreateLiftsDoubleOptInToTopLevel(): void
    {
        $client = $this->client();
        $client->subscribers->create([
            'email' => 'a@b.com',
            'double_opt_in' => true,
            'confirmation_template_id' => 7,
        ]);

        self::assertSame([
            'subscriber' => ['email' => 'a@b.com'],
            'double_opt_in' => true,
            'confirmation_template_id' => 7,
        ], $this->http->last()['body']);
    }

    public function testSubscribersUpdate(): void
    {
        $client = $this->client();
        $client->subscribers->update('a@b.com', ['first_name' => 'Grace']);

        self::assertSame('PATCH', $this->http->last()['method']);
        self::assertSame(
            ['email' => 'a@b.com', 'subscriber' => ['first_name' => 'Grace']],
            $this->http->last()['body']
        );
    }

    public function testSubscriberTagOperations(): void
    {
        $client = $this->client();

        $client->subscribers->addTags('a@b.com', ['vip']);
        self::assertSame('/api/v1/subscribers/add_tag.json', $this->http->last()['path']);
        self::assertSame(['email' => 'a@b.com', 'tags' => ['vip']], $this->http->last()['body']);

        $client->subscribers->removeTags('a@b.com', ['vip']);
        self::assertSame('DELETE', $this->http->last()['method']);
        self::assertSame('/api/v1/subscribers/remove_tag.json', $this->http->last()['path']);
    }

    public function testSubscriberLifecycleActions(): void
    {
        $client = $this->client();

        foreach (['activate', 'deactivate', 'unsubscribe', 'resubscribe', 'redact'] as $action) {
            $client->subscribers->{$action}('a@b.com');
            self::assertSame('POST', $this->http->last()['method'], $action);
            self::assertSame("/api/v1/subscribers/{$action}.json", $this->http->last()['path']);
            self::assertSame(['email' => 'a@b.com'], $this->http->last()['body']);
        }
    }

    // --- Broadcasts ---------------------------------------------------------

    public function testBroadcastsCrudIsWrapped(): void
    {
        $client = $this->client();

        $client->broadcasts->list();
        self::assertSame('/api/v1/broadcasts', $this->http->last()['path']);

        $client->broadcasts->get(5);
        self::assertSame('/api/v1/broadcasts/5', $this->http->last()['path']);

        $client->broadcasts->create(['subject' => 'Hello']);
        self::assertSame(['broadcast' => ['subject' => 'Hello']], $this->http->last()['body']);

        $client->broadcasts->update(5, ['subject' => 'Edited']);
        self::assertSame('PATCH', $this->http->last()['method']);
        self::assertSame(['broadcast' => ['subject' => 'Edited']], $this->http->last()['body']);

        $client->broadcasts->delete(5);
        self::assertSame('DELETE', $this->http->last()['method']);
    }

    public function testBroadcastSendScheduleCancel(): void
    {
        $client = $this->client();

        $client->broadcasts->send(5);
        self::assertSame('/api/v1/broadcasts/5/send_broadcast', $this->http->last()['path']);

        $client->broadcasts->schedule(5, '2026-08-01T09:00:00Z', 'UTC');
        self::assertSame('/api/v1/broadcasts/5/schedule_broadcast', $this->http->last()['path']);
        self::assertSame(
            ['scheduled_send_at' => '2026-08-01T09:00:00Z', 'scheduled_timezone' => 'UTC'],
            $this->http->last()['body']
        );

        $client->broadcasts->cancelSchedule(5);
        self::assertSame('/api/v1/broadcasts/5/cancel_schedule', $this->http->last()['path']);
    }

    public function testBroadcastStatistics(): void
    {
        $client = $this->client();

        $client->broadcasts->statistics(5);
        self::assertSame('/api/v1/broadcasts/5/statistics', $this->http->last()['path']);

        $client->broadcasts->statisticsTimeline(5, ['interval' => 'hour']);
        self::assertSame('/api/v1/broadcasts/5/statistics/timeline', $this->http->last()['path']);

        $client->broadcasts->statisticsLinks(5);
        self::assertSame('/api/v1/broadcasts/5/statistics/links', $this->http->last()['path']);

        $client->broadcasts->diagnostics(5);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/broadcasts/5/diagnostics', $this->http->last()['path']);

        // Broadcast 3.14: the email as sent; subscriber_id only when given.
        $client->broadcasts->rendered(5);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/broadcasts/5/rendered', $this->http->last()['path']);
        self::assertSame([], $this->http->last()['query']);

        $client->broadcasts->rendered(5, subscriberId: 42);
        self::assertSame(['subscriber_id' => '42'], $this->http->last()['query']);
    }

    // --- Sequences ----------------------------------------------------------

    public function testWrappedBodiesAreSentUnchanged(): void
    {
        $client = $this->client();

        $client->broadcasts->create(['broadcast' => ['subject' => 'Hello']]);
        self::assertSame(['broadcast' => ['subject' => 'Hello']], $this->http->last()['body']);

        $client->sequences->createStep(3, ['sequence_step' => ['subject' => 'Day 1']]);
        self::assertSame(['sequence_step' => ['subject' => 'Day 1']], $this->http->last()['body']);
    }

    public function testTaggifyListAndEmailHeadersLandInsideTheWrapper(): void
    {
        $client = $this->client();

        $client->broadcasts->update(5, ['taggify_list' => 'a,b', 'email_headers' => ['X-Foo' => 'bar']]);
        self::assertSame(
            ['broadcast' => ['taggify_list' => 'a,b', 'email_headers' => ['X-Foo' => 'bar']]],
            $this->http->last()['body']
        );

        $client->sequences->updateStep(3, 9, ['taggify_list' => 'x']);
        self::assertSame(['sequence_step' => ['taggify_list' => 'x']], $this->http->last()['body']);
    }

    public function testSequencesCrudAndSteps(): void
    {
        $client = $this->client();

        $client->sequences->list();
        self::assertSame('/api/v1/sequences', $this->http->last()['path']);

        $client->sequences->get(3);
        self::assertArrayNotHasKey('include_steps', $this->http->last()['query']);

        $client->sequences->get(3, true);
        self::assertSame('true', $this->http->last()['query']['include_steps']);

        $client->sequences->addSubscriber(3, ['email' => 'a@b.com']);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/sequences/3/add_subscriber', $this->http->last()['path']);
        self::assertSame(['subscriber' => ['email' => 'a@b.com']], $this->http->last()['body']);

        $client->sequences->addSubscriber(3, ['email' => 'a@b.com', 'first_name' => 'Ada', 'last_name' => 'Lovelace']);
        self::assertSame(
            ['subscriber' => ['email' => 'a@b.com', 'first_name' => 'Ada', 'last_name' => 'Lovelace']],
            $this->http->last()['body'],
        );

        // An already-wrapped array is not wrapped twice.
        $client->sequences->addSubscriber(3, ['subscriber' => ['email' => 'a@b.com', 'first_name' => 'Ada']]);
        self::assertSame(['subscriber' => ['email' => 'a@b.com', 'first_name' => 'Ada']], $this->http->last()['body']);

        $client->sequences->removeSubscriber(3, 'a@b.com');
        self::assertSame('DELETE', $this->http->last()['method']);
        self::assertSame('/api/v1/sequences/3/remove_subscriber', $this->http->last()['path']);
        self::assertSame(['subscriber' => ['email' => 'a@b.com']], $this->http->last()['body']);
        self::assertSame([], $this->http->last()['query']);

        $client->sequences->listSubscribers(3, 2);
        self::assertSame('2', $this->http->last()['query']['page']);

        $client->sequences->diagnostics(3);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/sequences/3/diagnostics', $this->http->last()['path']);

        // Broadcast 3.13 filters, sent only when given; booleans go as true/false.
        $client->sequences->listSubscribers(3, status: 'active', stepId: 5, waitingForRoom: true);
        self::assertSame('/api/v1/sequences/3/list_subscribers', $this->http->last()['path']);
        self::assertSame(
            ['page' => '1', 'status' => 'active', 'step_id' => '5', 'waiting_for_room' => 'true'],
            $this->http->last()['query']
        );

        $client->sequences->listSubscribers(3, waitingForRoom: false);
        self::assertSame(['page' => '1', 'waiting_for_room' => 'false'], $this->http->last()['query']);

        $client->sequences->listSubscribers(3);
        self::assertSame(['page' => '1'], $this->http->last()['query']);

        $client->sequences->listSteps(3);
        self::assertSame('/api/v1/sequences/3/steps', $this->http->last()['path']);

        $client->sequences->getStep(3, 9);
        self::assertSame('/api/v1/sequences/3/steps/9', $this->http->last()['path']);

        $client->sequences->createStep(3, ['subject' => 'Day 1']);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame(['sequence_step' => ['subject' => 'Day 1']], $this->http->last()['body']);

        $client->sequences->updateStep(3, 9, ['subject' => 'Day 2']);
        self::assertSame('PATCH', $this->http->last()['method']);
        self::assertSame(['sequence_step' => ['subject' => 'Day 2']], $this->http->last()['body']);

        $client->sequences->create(['label' => 'Welcome']);
        self::assertSame(['sequence' => ['label' => 'Welcome']], $this->http->last()['body']);

        $client->sequences->update(3, ['label' => 'Hi']);
        self::assertSame(['sequence' => ['label' => 'Hi']], $this->http->last()['body']);

        $client->sequences->moveStep(3, 9, 4);
        self::assertSame('/api/v1/sequences/3/steps/9/move', $this->http->last()['path']);
        self::assertSame(['under_id' => 4], $this->http->last()['body']);

        $client->sequences->deleteStep(3, 9);
        self::assertSame('DELETE', $this->http->last()['method']);
    }

    public function testSequenceDraftsAndVersions(): void
    {
        $client = $this->client();

        // Broadcast 3.14: the draft, publish and discard.
        $client->sequences->draft(3);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/sequences/3/draft', $this->http->last()['path']);

        $client->sequences->publish(3);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/sequences/3/publish', $this->http->last()['path']);

        $client->sequences->discardDraft(3);
        self::assertSame('DELETE', $this->http->last()['method']);
        self::assertSame('/api/v1/sequences/3/draft', $this->http->last()['path']);

        // version is sent only when given.
        $client->sequences->listSteps(3, 'live');
        self::assertSame('/api/v1/sequences/3/steps', $this->http->last()['path']);
        self::assertSame(['version' => 'live'], $this->http->last()['query']);

        $client->sequences->listSteps(3);
        self::assertSame([], $this->http->last()['query']);

        $client->sequences->getStep(3, 9, version: 'draft');
        self::assertSame('/api/v1/sequences/3/steps/9', $this->http->last()['path']);
        self::assertSame(['version' => 'draft'], $this->http->last()['query']);

        $client->sequences->get(3, includeSteps: true, version: 'live');
        self::assertSame(['include_steps' => 'true', 'version' => 'live'], $this->http->last()['query']);
    }

    // --- Topics -----------------------------------------------------------------

    public function testTopics(): void
    {
        $client = $this->client();

        $client->topics->list();
        self::assertSame('/api/v1/topics.json', $this->http->last()['path']);

        $client->topics->get(3);
        self::assertSame('/api/v1/topics/3.json', $this->http->last()['path']);

        $client->topics->create(['name' => 'Webinars', 'custom_data_key' => 'sub_webinars']);
        self::assertSame(['POST', '/api/v1/topics'], [$this->http->last()['method'], $this->http->last()['path']]);
        self::assertSame(['topic' => ['name' => 'Webinars', 'custom_data_key' => 'sub_webinars']], $this->http->last()['body']);

        $client->topics->update(3, ['unset_receives' => true]);
        self::assertSame(['PATCH', '/api/v1/topics/3'], [$this->http->last()['method'], $this->http->last()['path']]);
        self::assertSame(['topic' => ['unset_receives' => true]], $this->http->last()['body']);

        $client->topics->delete(3);
        self::assertSame(['DELETE', '/api/v1/topics/3'], [$this->http->last()['method'], $this->http->last()['path']]);
    }

    public function testSubscriberUpdateCustomDataMode(): void
    {
        $client = $this->client();

        $client->subscribers->update('a@b.com', ['custom_data' => ['sub_offers' => false]], 'merge');
        self::assertSame(
            ['email' => 'a@b.com', 'subscriber' => ['custom_data' => ['sub_offers' => false]], 'custom_data_mode' => 'merge'],
            $this->http->last()['body']
        );

        $client->subscribers->update('a@b.com', ['first_name' => 'Grace']);
        self::assertSame(['email' => 'a@b.com', 'subscriber' => ['first_name' => 'Grace']], $this->http->last()['body']);
    }

    // --- Segments, templates, forms -----------------------------------------

    public function testSegments(): void
    {
        $client = $this->client();

        $client->segments->list();
        self::assertSame('/api/v1/segments.json', $this->http->last()['path']);

        $client->segments->get(2);
        self::assertSame('/api/v1/segments/2.json', $this->http->last()['path']);

        $client->segments->create(['name' => 'VIPs']);
        self::assertSame('/api/v1/segments', $this->http->last()['path']);
        self::assertSame(['segment' => ['name' => 'VIPs']], $this->http->last()['body']);

        $client->segments->update(2, ['name' => 'Renamed']);
        self::assertSame(['segment' => ['name' => 'Renamed']], $this->http->last()['body']);
    }

    public function testTemplates(): void
    {
        $client = $this->client();

        $client->templates->create(['label' => 'Welcome']);
        self::assertSame(['template' => ['label' => 'Welcome']], $this->http->last()['body']);

        $settings = ['confirmed' => ['heading' => "You're in", 'body' => 'Thanks.']];
        $client->templates->create(['label' => 'C', 'confirmation_page_settings' => $settings]);
        self::assertSame($settings, $this->http->last()['body']['template']['confirmation_page_settings']);
    }

    public function testOptInForms(): void
    {
        $client = $this->client();

        $client->optInForms->create(['label' => 'Footer']);
        self::assertSame(['opt_in_form' => ['label' => 'Footer']], $this->http->last()['body']);

        $client->optInForms->analytics(6, '2026-01-01', '2026-02-01');
        self::assertSame('/api/v1/opt_in_forms/6/analytics', $this->http->last()['path']);
        self::assertSame('2026-01-01', $this->http->last()['query']['start_date']);

        $client->optInForms->analytics(6);
        self::assertSame([], $this->http->last()['query']);

        $client->optInForms->createVariant(6, 'B', 50);
        self::assertSame(['name' => 'B', 'weight' => 50], $this->http->last()['body']);

        $client->optInForms->duplicate(6, 'Copy');
        self::assertSame(['label' => 'Copy'], $this->http->last()['body']);
    }

    public function testAnalyticsCoercesADateTime(): void
    {
        $client = $this->client();
        $client->optInForms->analytics(6, new \DateTimeImmutable('2026-01-01T00:00:00+00:00'));
        self::assertSame('2026-01-01T00:00:00+00:00', $this->http->last()['query']['start_date']);
    }

    public function testTriggerFrequencies(): void
    {
        self::assertSame(
            ['always', 'every_visit', 'once_per_session', 'once_per_day', 'once_per_week', 'once', 'once_per_days'],
            \Broadcast\Resources\OptInForms::TRIGGER_FREQUENCIES
        );
    }

    // The server decides which words it accepts; the client sends what it is
    // given, so an older server is never refused a word it would take.
    public function testTriggerSettingsPassThroughVerbatim(): void
    {
        $client = $this->client();
        $client->optInForms->update(6, ['trigger_settings' => ['frequency' => 'weekly']]);
        self::assertSame(['opt_in_form' => ['trigger_settings' => ['frequency' => 'weekly']]], $this->http->last()['body']);
    }

    public function testUnknownFrequencyThrowsValidationException(): void
    {
        $message = 'Trigger settings frequency "weekly" is not known. '
            . 'Use one of: always, every_visit, once_per_session, once_per_day, once_per_week, once';
        $client = $this->client(['status' => 422, 'body' => ['error' => $message]]);

        $this->expectException(\Broadcast\Exception\ValidationException::class);
        $this->expectExceptionMessage('"weekly" is not known');
        $client->optInForms->update(6, ['trigger_settings' => ['frequency' => 'weekly']]);
    }

    // --- Email servers ------------------------------------------------------

    public function testEmailServers(): void
    {
        $client = $this->client();

        $client->emailServers->list(10, 5);
        self::assertSame('10', $this->http->last()['query']['limit']);

        $client->emailServers->create(['name' => 'SES']);
        self::assertSame(['email_server' => ['name' => 'SES']], $this->http->last()['body']);

        $client->emailServers->testConnection(8);
        self::assertSame('/api/v1/email_servers/8/test_connection', $this->http->last()['path']);

        $client->emailServers->copyToChannel(8, 42);
        self::assertSame(['target_channel_id' => 42], $this->http->last()['body']);

        $client->emailServers->usage(8);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/email_servers/8/usage', $this->http->last()['path']);
    }

    public function testUpdateStripsBulletMaskedCredentials(): void
    {
        $logger = new RecordingLogger();
        $client = $this->client([], ['logger' => $logger]);

        $client->emailServers->update(8, [
            'name' => 'Renamed',
            'smtp_password' => '••••••••',
            'aws_secret_access_key' => 'AKIA••••••••WXYZ',
        ]);

        self::assertSame(['email_server' => ['name' => 'Renamed']], $this->http->last()['body']);
        self::assertCount(2, $logger->warnings);
    }

    public function testARealCredentialIsSentThrough(): void
    {
        $client = $this->client();
        $client->emailServers->update(8, ['smtp_password' => 'genuinely-new-password']);
        self::assertSame(
            ['email_server' => ['smtp_password' => 'genuinely-new-password']],
            $this->http->last()['body']
        );
    }

    public function testOnlyKnownCredentialFieldsAreScrubbed(): void
    {
        $client = $this->client();
        $client->emailServers->update(8, ['name' => '••••••••']);
        self::assertSame(['email_server' => ['name' => '••••••••']], $this->http->last()['body']);
    }

    // --- Webhook endpoints & transactionals ---------------------------------

    public function testWebhookEndpoints(): void
    {
        $client = $this->client();

        $client->webhookEndpoints->create(['url' => 'https://x.com/hook']);
        self::assertSame(['webhook_endpoint' => ['url' => 'https://x.com/hook']], $this->http->last()['body']);

        $client->webhookEndpoints->test(1);
        self::assertSame(['event_type' => 'test.webhook'], $this->http->last()['body']);

        $client->webhookEndpoints->test(1, 'email.sent');
        self::assertSame(['event_type' => 'email.sent'], $this->http->last()['body']);

        $client->webhookEndpoints->deliveries(1, ['page' => 2]);
        self::assertSame('/api/v1/webhook_endpoints/1/deliveries', $this->http->last()['path']);

        // Broadcast 3.14: send a delivery again.
        $client->webhookEndpoints->retryDelivery(1, 55);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/webhook_endpoints/1/deliveries/55/retry', $this->http->last()['path']);
    }

    public function testTransactionalCreateIsFlat(): void
    {
        $client = $this->client();
        $client->transactionals->create([
            'to' => 'a@b.com',
            'subject' => 'Receipt',
            'body' => '<p>T</p>',
            'reply_to' => 's@b.com',
        ]);

        self::assertSame('/api/v1/transactionals.json', $this->http->last()['path']);
        self::assertSame(
            ['to' => 'a@b.com', 'subject' => 'Receipt', 'body' => '<p>T</p>', 'reply_to' => 's@b.com'],
            $this->http->last()['body']
        );
    }

    public function testTransactionalOmitsUnprovidedKeys(): void
    {
        $client = $this->client();
        $client->transactionals->create(['to' => 'a@b.com', 'subject' => 'Hi', 'body' => 'x']);

        $keys = array_keys($this->http->last()['body']);
        sort($keys);
        self::assertSame(['body', 'subject', 'to'], $keys);
    }

    public function testIdempotencyKeyIsAHeaderNotABodyField(): void
    {
        $client = $this->client();
        $client->transactionals->create([
            'to' => 'a@b.com', 'subject' => 'S', 'body' => 'B', 'idempotency_key' => 'order-42',
        ]);

        self::assertSame('order-42', $this->http->last()['headers']['idempotency-key']);
        self::assertArrayNotHasKey('idempotency_key', $this->http->last()['body']);
    }

    public function testBlankIdempotencyKeySendsNoHeader(): void
    {
        $client = $this->client();
        $client->transactionals->create(['to' => 'a@b.com', 'subject' => 'S', 'body' => 'B', 'idempotency_key' => '   ']);
        self::assertArrayNotHasKey('idempotency-key', $this->http->last()['headers']);
    }

    public function testRejectsAnOverLongIdempotencyKeyBeforeSending(): void
    {
        $client = $this->client();

        try {
            $client->transactionals->create([
                'to' => 'a@b.com', 'subject' => 'S', 'body' => 'B', 'idempotency_key' => str_repeat('x', 256),
            ]);
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            self::assertMatchesRegularExpression('/255 characters or fewer/', $e->getMessage());
        }
        self::assertCount(0, $this->http->calls, 'must not have issued the request');
    }

    public function testAcceptsExactly255(): void
    {
        $client = $this->client();
        $client->transactionals->create([
            'to' => 'a@b.com', 'subject' => 'S', 'body' => 'B', 'idempotency_key' => str_repeat('x', 255),
        ]);
        self::assertSame(255, strlen($this->http->last()['headers']['idempotency-key']));
    }

    public function testGetTransactional(): void
    {
        $client = $this->client();
        $client->transactionals->get(11);
        self::assertSame('/api/v1/transactionals/11.json', $this->http->last()['path']);
    }

    public function testSendEmailShim(): void
    {
        $client = $this->client();
        $client->sendEmail('a@b.com', 'S', 'B');
        self::assertSame('/api/v1/transactionals.json', $this->http->last()['path']);
        self::assertSame(['to' => 'a@b.com', 'subject' => 'S', 'body' => 'B'], $this->http->last()['body']);
    }

    // --- Autopilots ---------------------------------------------------------

    public function testAutopilotsCrudAndLifecycle(): void
    {
        $client = $this->client();

        $client->autopilots->list();
        self::assertSame('/api/v1/autopilots', $this->http->last()['path']);

        $client->autopilots->create(['name' => 'Weekly']);
        self::assertSame(['autopilot' => ['name' => 'Weekly']], $this->http->last()['body']);

        foreach (['activate', 'pause', 'deactivate'] as $action) {
            $client->autopilots->{$action}(2);
            self::assertSame("/api/v1/autopilots/2/{$action}", $this->http->last()['path']);
        }

        $client->autopilots->triggerRun(2);
        self::assertSame('/api/v1/autopilots/2/trigger_run', $this->http->last()['path']);

        $client->autopilots->runs(2, ['limit' => 10]);
        self::assertSame('/api/v1/autopilots/2/runs', $this->http->last()['path']);

        $client->autopilots->delete(2);
        self::assertSame('DELETE', $this->http->last()['method']);
    }

    public function testAutopilotUpdateStripsAMaskedKey(): void
    {
        $logger = new RecordingLogger();
        $client = $this->client([], ['logger' => $logger]);

        $client->autopilots->update(2, ['openrouter_api_key' => '••••••••', 'ai_model' => 'openai/gpt-4o']);

        self::assertSame(['autopilot' => ['ai_model' => 'openai/gpt-4o']], $this->http->last()['body']);
        self::assertCount(1, $logger->warnings);
    }

    public function testARealAutopilotKeyIsSent(): void
    {
        $client = $this->client();
        $client->autopilots->update(2, ['openrouter_api_key' => 'sk-or-v1-realkey']);
        self::assertSame(['autopilot' => ['openrouter_api_key' => 'sk-or-v1-realkey']], $this->http->last()['body']);
    }

    // --- Channel scoping ----------------------------------------------------

    public function testChannelIdIsInjectedIntoQueryParams(): void
    {
        $client = $this->client([], ['broadcastChannelId' => 42]);
        $client->broadcasts->list();
        self::assertSame('42', $this->http->last()['query']['broadcast_channel_id']);
    }

    public function testChannelIdIsInjectedIntoBodies(): void
    {
        $client = $this->client([], ['broadcastChannelId' => 42]);
        $client->broadcasts->create(['subject' => 'Hi']);
        self::assertSame(['broadcast' => ['subject' => 'Hi'], 'broadcast_channel_id' => 42], $this->http->last()['body']);
    }

    public function testAnExplicitChannelIdWins(): void
    {
        $client = $this->client([], ['broadcastChannelId' => 42]);
        $client->broadcasts->list(['broadcast_channel_id' => 7]);
        self::assertSame('7', $this->http->last()['query']['broadcast_channel_id']);
    }

    public function testWithChannelScopesOnlyItsBlock(): void
    {
        $client = $this->client();

        $client->withChannel(99, function () use ($client): void {
            $client->broadcasts->list();
        });
        self::assertSame('99', $this->http->last()['query']['broadcast_channel_id']);

        $client->broadcasts->list();
        self::assertArrayNotHasKey('broadcast_channel_id', $this->http->last()['query']);
    }

    public function testWithChannelRestoresOnException(): void
    {
        $client = $this->client([], ['broadcastChannelId' => 42]);

        try {
            $client->withChannel(99, static function (): void {
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
            // expected
        }

        $client->broadcasts->list();
        self::assertSame('42', $this->http->last()['query']['broadcast_channel_id']);
    }

    public function testWithChannelReturnsTheCallbackResult(): void
    {
        $client = $this->client();
        self::assertSame('returned', $client->withChannel(99, static fn () => 'returned'));
    }

    public function testSuppressions(): void
    {
        $client = $this->client();

        $client->suppressions->list(['page' => 2, 'email' => 'example.com']);
        self::assertSame('/api/v1/suppressions.json', $this->http->last()['path']);
        self::assertSame('2', $this->http->last()['query']['page']);
        self::assertSame('example.com', $this->http->last()['query']['email']);

        $client->suppressions->add('blocked@example.com');
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/suppressions.json', $this->http->last()['path']);
        self::assertSame(['email' => 'blocked@example.com'], $this->http->last()['body']);

        $client->suppressions->remove('blocked@example.com');
        self::assertSame('DELETE', $this->http->last()['method']);
        self::assertSame('/api/v1/suppressions.json', $this->http->last()['path']);
        self::assertSame(['email' => 'blocked@example.com'], $this->http->last()['body']);

        $client->suppressions->bulkAdd(['a@example.com', 'b@example.com']);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/suppressions/bulk.json', $this->http->last()['path']);
        self::assertSame(['emails' => ['a@example.com', 'b@example.com']], $this->http->last()['body']);

        $client->suppressions->bulkRemove(['a@example.com']);
        self::assertSame('DELETE', $this->http->last()['method']);
        self::assertSame('/api/v1/suppressions/bulk.json', $this->http->last()['path']);
        self::assertSame(['emails' => ['a@example.com']], $this->http->last()['body']);
    }

    public function testSuppressionsCheck(): void
    {
        $client = $this->client([
            ['body' => ['email' => 'blocked@example.com', 'suppressed' => true, 'scope' => 'global']],
        ]);

        $result = $client->suppressions->check('blocked@example.com');
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/suppressions/check.json', $this->http->last()['path']);
        self::assertSame('blocked@example.com', $this->http->last()['query']['email']);
        self::assertTrue($result['suppressed']);
        self::assertSame('global', $result['scope']);
    }

    public function testGlobalSuppressions(): void
    {
        $client = $this->client();

        $client->globalSuppressions->list();
        self::assertSame('/api/v1/global_suppressions.json', $this->http->last()['path']);

        $client->globalSuppressions->add('blocked@example.com');
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/global_suppressions.json', $this->http->last()['path']);
        self::assertSame(['email' => 'blocked@example.com'], $this->http->last()['body']);

        $client->globalSuppressions->remove('blocked@example.com');
        self::assertSame('DELETE', $this->http->last()['method']);
        self::assertSame('/api/v1/global_suppressions.json', $this->http->last()['path']);

        $client->globalSuppressions->bulkAdd(['a@example.com']);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/global_suppressions/bulk.json', $this->http->last()['path']);

        $client->globalSuppressions->bulkRemove(['a@example.com']);
        self::assertSame('DELETE', $this->http->last()['method']);
        self::assertSame('/api/v1/global_suppressions/bulk.json', $this->http->last()['path']);
        self::assertSame(['emails' => ['a@example.com']], $this->http->last()['body']);
    }

    public function testChannelDesignReadsTheResolvedBrandKit(): void
    {
        $client = $this->client([
            ['body' => [
                'colors' => ['accent' => '#2563eb', 'text' => '#18181b'],
                'typography' => ['font' => 'georgia', 'font_stack' => 'Georgia, serif'],
                'layout' => ['width' => 600, 'radius' => 8],
                'brand' => [
                    'logo_url' => null,
                    'logo_width' => 180,
                    'website_url' => 'https://acme.example',
                    'social_links' => [['network' => 'x', 'url' => 'https://x.com/acme']],
                    'social_icon_style' => 'dark',
                ],
            ]],
        ]);

        $design = $client->channelDesign->get();
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/channel/design', $this->http->last()['path']);
        self::assertSame([], $this->http->last()['query']);
        self::assertSame('#2563eb', $design['colors']['accent']);
        self::assertSame(600, $design['layout']['width']);
        self::assertNull($design['brand']['logo_url']);
    }

    // Broadcast 2.46.0: the brand kit is writable, partial, under channel_design.
    public function testChannelDesignUpdateSendsAPartialKitAndExposesWarnings(): void
    {
        $client = $this->client([
            ['body' => [
                'colors' => ['accent' => '#ff5500'],
                'warnings' => [['code' => 'unrecognized_parameter', 'param' => 'channel_design.layout.width', 'message' => 'read-only']],
            ]],
        ]);

        $kit = $client->channelDesign->update(['colors' => ['accent' => '#ff5500'], 'brand' => ['logo_url' => null]]);
        self::assertSame('PATCH', $this->http->last()['method']);
        self::assertSame('/api/v1/channel/design', $this->http->last()['path']);
        self::assertSame(
            ['channel_design' => ['colors' => ['accent' => '#ff5500'], 'brand' => ['logo_url' => null]]],
            $this->http->last()['body']
        );
        self::assertSame('#ff5500', $kit['colors']['accent']);
        self::assertSame('channel_design.layout.width', $kit->warnings()[0]->param);
    }

    // --- Channel settings (Broadcast 2.46.0) ------------------------------------

    public function testChannelSettingsGetReadsTheSettings(): void
    {
        $client = $this->client([['body' => ['general' => ['name' => 'Northwind', 'language' => 'de']]]]);

        $settings = $client->channelSettings->get();
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/channel/settings', $this->http->last()['path']);
        self::assertSame([], $this->http->last()['query']);
        self::assertSame('de', $settings['general']['language']);
    }

    public function testChannelSettingsUpdateSendsPartialGroupsAndExposesWarnings(): void
    {
        $client = $this->client([
            ['body' => [
                'general' => ['name' => 'Northwind'],
                'warnings' => [['code' => 'unrecognized_parameter', 'param' => 'channel_settings.general.domain', 'message' => 'ignored']],
            ]],
        ]);
        $legal = ['legal_notice_url' => 'https://northwind.example/impressum'];

        $result = $client->channelSettings->update(['unsubscribe_page' => $legal]);
        self::assertSame('PATCH', $this->http->last()['method']);
        self::assertSame('/api/v1/channel/settings', $this->http->last()['path']);
        self::assertSame(['channel_settings' => ['unsubscribe_page' => $legal]], $this->http->last()['body']);
        self::assertSame('channel_settings.general.domain', $result->warnings()[0]->param);
    }

    // --- File assets (Broadcast 2.48.0) -----------------------------------------

    private const PNG_BYTES = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR";

    private const FILE_ASSET = [
        'id' => 5,
        'filename' => 'logo.png',
        'content_type' => 'image/png',
        'byte_size' => 16,
        'url' => 'https://mail.example.com/files/abc-logo.png',
        'created_at' => '2026-10-14T09:00:00Z',
    ];

    public function testFileAssetsIsExposedOnTheClient(): void
    {
        $client = $this->client();
        self::assertInstanceOf(\Broadcast\Resources\FileAssets::class, $client->fileAssets);
    }

    public function testFileAssetsList(): void
    {
        $client = $this->client([['body' => ['data' => [self::FILE_ASSET], 'total' => 1]]]);

        $files = $client->fileAssets->list(['filter' => 'logo', 'limit' => 10, 'offset' => 20]);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/file_assets', $this->http->last()['path']);
        self::assertSame(['filter' => 'logo', 'limit' => '10', 'offset' => '20'], $this->http->last()['query']);
        self::assertSame(1, $files['total']);
        self::assertSame('logo.png', $files['data'][0]['filename']);
    }

    public function testFileAssetsGet(): void
    {
        $client = $this->client([['body' => self::FILE_ASSET]]);

        $file = $client->fileAssets->get(5);
        self::assertSame(['GET', '/api/v1/file_assets/5'], [$this->http->last()['method'], $this->http->last()['path']]);
        self::assertSame('https://mail.example.com/files/abc-logo.png', $file['url']);
    }

    public function testFileAssetsUploadFromAPathSendsMultipart(): void
    {
        $path = sys_get_temp_dir() . '/broadcast-php-test-logo.png';
        file_put_contents($path, self::PNG_BYTES);
        $client = $this->client([['status' => 201, 'body' => self::FILE_ASSET]]);

        try {
            $file = $client->fileAssets->upload($path, ['channel_restricted' => true, 'idempotency_key' => 'logo-1']);
        } finally {
            unlink($path);
        }

        $call = $this->http->last();
        self::assertSame(['POST', '/api/v1/file_assets'], [$call['method'], $call['path']]);
        self::assertSame('logo-1', $call['headers']['idempotency-key']);
        self::assertMatchesRegularExpression('#^multipart/form-data; boundary=(\S+)$#', $call['headers']['content-type']);
        $parts = self::multipartParts($call);

        self::assertSame('form-data; name="file"; filename="broadcast-php-test-logo.png"', $parts['file']['disposition']);
        self::assertSame('image/png', $parts['file']['type']);
        self::assertSame(self::PNG_BYTES, $parts['file']['body']);
        self::assertSame('true', $parts['channel_restricted']['body']);
        self::assertSame(5, $file['id']);
        self::assertSame(201, $file->status());
    }

    public function testFileAssetsUploadFromAStream(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertNotFalse($stream);
        fwrite($stream, self::PNG_BYTES);
        rewind($stream);
        $client = $this->client([['status' => 201, 'body' => self::FILE_ASSET]]);

        $client->fileAssets->upload($stream, ['filename' => 'banner.JPG']);

        $parts = self::multipartParts($this->http->last());
        self::assertSame('form-data; name="file"; filename="banner.JPG"', $parts['file']['disposition']);
        self::assertSame('image/jpeg', $parts['file']['type']);
        self::assertSame(self::PNG_BYTES, $parts['file']['body']);
        self::assertArrayNotHasKey('channel_restricted', $parts);
        self::assertArrayNotHasKey('idempotency-key', $this->http->last()['headers']);
    }

    public function testFileAssetsUploadHonoursAnExplicitContentType(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertNotFalse($stream);
        fwrite($stream, self::PNG_BYTES);
        rewind($stream);
        $client = $this->client([['status' => 201, 'body' => self::FILE_ASSET]]);

        $client->fileAssets->upload($stream, ['filename' => 'logo', 'content_type' => 'image/png', 'channel_restricted' => false]);

        $parts = self::multipartParts($this->http->last());
        self::assertSame('image/png', $parts['file']['type']);
        self::assertSame('false', $parts['channel_restricted']['body']);
    }

    public function testFileAssetsUploadFromAStreamNeedsAFilename(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertNotFalse($stream);
        $client = $this->client();

        try {
            $client->fileAssets->upload($stream);
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('filename', $e->getMessage());
        }
        self::assertCount(0, $this->http->calls, 'must not have issued the request');
    }

    public function testFileAssetsUploadOfAMissingPathFailsBeforeSending(): void
    {
        $client = $this->client();

        try {
            $client->fileAssets->upload('/nonexistent/broadcast-php/logo.png');
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('/nonexistent/broadcast-php/logo.png', $e->getMessage());
        }
        self::assertCount(0, $this->http->calls, 'must not have issued the request');
    }

    public function testFileAssetsUploadCarriesTheChannelIdAsAPart(): void
    {
        $stream = fopen('php://memory', 'r+b');
        self::assertNotFalse($stream);
        $client = $this->client([['status' => 201, 'body' => self::FILE_ASSET]], ['broadcastChannelId' => 42]);

        $client->fileAssets->upload($stream, ['filename' => 'logo.png']);

        self::assertSame('42', self::multipartParts($this->http->last())['broadcast_channel_id']['body']);
    }

    public function testFileAssetsUploadBase64SendsJson(): void
    {
        $client = $this->client([['status' => 201, 'body' => self::FILE_ASSET]]);
        $data = base64_encode(self::PNG_BYTES);

        $client->fileAssets->uploadBase64([
            'filename' => 'logo.png',
            'data' => $data,
            'content_type' => 'image/png',
            'channel_restricted' => true,
            'idempotency_key' => 'logo-2',
        ]);

        $call = $this->http->last();
        self::assertSame(['POST', '/api/v1/file_assets'], [$call['method'], $call['path']]);
        self::assertSame('application/json', $call['headers']['content-type']);
        self::assertSame('logo-2', $call['headers']['idempotency-key']);
        self::assertSame(
            ['filename' => 'logo.png', 'data' => $data, 'content_type' => 'image/png', 'channel_restricted' => true],
            $call['body']
        );
    }

    public function testFileAssetsUploadBase64OmitsUnprovidedKeys(): void
    {
        $client = $this->client([['status' => 201, 'body' => self::FILE_ASSET]]);

        $client->fileAssets->uploadBase64(['filename' => 'logo.png', 'data' => 'iVBORw0KGgo=']);

        self::assertSame(['filename' => 'logo.png', 'data' => 'iVBORw0KGgo='], $this->http->last()['body']);
    }

    public function testFileAssetsDelete(): void
    {
        $client = $this->client([['body' => ['message' => 'File asset deleted successfully']]]);

        $result = $client->fileAssets->delete(5);
        self::assertSame(['DELETE', '/api/v1/file_assets/5'], [$this->http->last()['method'], $this->http->last()['path']]);
        self::assertSame('File asset deleted successfully', $result['message']);
    }

    public function testFileAssetsDeleteOfABrandKitLogoThrowsValidationException(): void
    {
        $error = "This file is the channel's Brand Kit logo. Choose another logo (or none) in Settings > Brand Kit "
            . 'or with PATCH /api/v1/channel/design, then delete the file.';
        $client = $this->client([['status' => 422, 'body' => ['error' => $error]]]);

        try {
            $client->fileAssets->delete(5);
            self::fail('expected ValidationException');
        } catch (\Broadcast\Exception\ValidationException $e) {
            self::assertSame($error, $e->getMessage());
        }
        self::assertCount(1, $this->http->calls, 'a 422 is not retried');
    }

    /**
     * Split a recorded multipart body into its parts, keyed by field name.
     *
     * @param array<string,mixed> $call
     * @return array<string,array{disposition:string,type:?string,body:string}>
     */
    private static function multipartParts(array $call): array
    {
        preg_match('#boundary=(\S+)$#', (string) $call['headers']['content-type'], $match);
        $boundary = $match[1] ?? '';
        $raw = (string) $call['rawBody'];
        self::assertStringEndsWith("--{$boundary}--\r\n", $raw);

        $parts = [];
        foreach (array_slice(explode("--{$boundary}", $raw), 1, -1) as $chunk) {
            [$head, $body] = explode("\r\n\r\n", substr($chunk, 2), 2);
            preg_match('#Content-Disposition: (.+)#', $head, $disposition);
            preg_match('#Content-Type: (.+)#', $head, $type);
            preg_match('#name="([^"]+)"#', $disposition[1], $name);
            $parts[$name[1]] = [
                'disposition' => trim($disposition[1]),
                'type' => isset($type[1]) ? trim($type[1]) : null,
                'body' => substr($body, 0, -2),
            ];
        }

        return $parts;
    }

    // --- Users ---------------------------------------------------------------

    public function testUsersIsExposedOnTheClient(): void
    {
        $client = $this->client();
        self::assertInstanceOf(\Broadcast\Resources\Users::class, $client->users);
    }

    public function testUsersList(): void
    {
        $client = $this->client();

        $client->users->list(['limit' => 10, 'offset' => 5, 'q' => 'ada', 'status' => 'active']);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/users', $this->http->last()['path']);
        self::assertSame(
            ['limit' => '10', 'offset' => '5', 'q' => 'ada', 'status' => 'active'],
            $this->http->last()['query']
        );
    }

    public function testUsersListOmitsNulls(): void
    {
        $client = $this->client();

        $client->users->list();
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/users', $this->http->last()['path']);
        self::assertSame([], $this->http->last()['query']);
    }

    public function testUsersGet(): void
    {
        $client = $this->client();

        $client->users->get(7);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7', $this->http->last()['path']);
    }

    public function testUsersCreate(): void
    {
        $client = $this->client();

        $client->users->create(['email' => 'ada@example.com', 'first_name' => 'Ada', 'last_name' => 'Lovelace']);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/users', $this->http->last()['path']);
        self::assertSame(
            ['user' => ['email' => 'ada@example.com', 'first_name' => 'Ada', 'last_name' => 'Lovelace']],
            $this->http->last()['body']
        );
    }

    public function testUsersUpdate(): void
    {
        $client = $this->client();

        $client->users->update(7, ['first_name' => 'Renamed']);
        self::assertSame('PATCH', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7', $this->http->last()['path']);
        self::assertSame(['user' => ['first_name' => 'Renamed']], $this->http->last()['body']);
    }

    public function testUsersDeactivateActivateDelete(): void
    {
        $client = $this->client();

        $client->users->deactivate(7);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7/deactivate', $this->http->last()['path']);

        $client->users->activate(7);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7/activate', $this->http->last()['path']);

        $client->users->delete(7);
        self::assertSame('DELETE', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7', $this->http->last()['path']);
    }

    public function testUsersChannelPermissions(): void
    {
        $client = $this->client();

        $client->users->channelPermissions(7);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7/channel_permissions', $this->http->last()['path']);
    }

    public function testUsersSetChannelPermissionsWithPermissions(): void
    {
        $client = $this->client();

        $client->users->setChannelPermissions(7, 3, ['permissions' => ['subscribers_read' => true]]);
        self::assertSame('PUT', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7/channel_permissions/3', $this->http->last()['path']);
        self::assertSame(['permissions' => ['subscribers_read' => true]], $this->http->last()['body']);
    }

    public function testUsersSetChannelPermissionsWithRole(): void
    {
        $client = $this->client();

        $client->users->setChannelPermissions(7, 3, ['role' => 'Viewer']);
        self::assertSame('PUT', $this->http->last()['method']);
        self::assertSame(['role' => 'Viewer'], $this->http->last()['body']);
    }

    public function testUsersSetChannelPermissionsWithPresetId(): void
    {
        $client = $this->client();

        $client->users->setChannelPermissions(7, 3, ['preset_id' => 12]);
        self::assertSame(['preset_id' => 12], $this->http->last()['body']);
    }

    public function testUsersSetChannelPermissionsRejectsZeroKeys(): void
    {
        $client = $this->client();

        try {
            $client->users->setChannelPermissions(7, 3, []);
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            self::assertMatchesRegularExpression('/exactly one of/', $e->getMessage());
        }
        self::assertCount(0, $this->http->calls, 'must not have issued the request');
    }

    public function testUsersSetChannelPermissionsRejectsMultipleKeys(): void
    {
        $client = $this->client();

        try {
            $client->users->setChannelPermissions(7, 3, ['role' => 'Viewer', 'preset_id' => 12]);
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            self::assertMatchesRegularExpression('/exactly one of/', $e->getMessage());
        }
        self::assertCount(0, $this->http->calls, 'must not have issued the request');
    }

    public function testUsersRemoveChannelPermissions(): void
    {
        $client = $this->client();

        $client->users->removeChannelPermissions(7, 3);
        self::assertSame('DELETE', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7/channel_permissions/3', $this->http->last()['path']);
    }

    public function testUsersBulkChannelPermissions(): void
    {
        $client = $this->client();

        $client->users->bulkChannelPermissions(7, [1, 2], ['role' => 'Editor']);
        self::assertSame('POST', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7/channel_permissions/bulk', $this->http->last()['path']);
        self::assertSame(
            ['broadcast_channel_ids' => [1, 2], 'role' => 'Editor'],
            $this->http->last()['body']
        );
    }

    public function testUsersBulkChannelPermissionsRejectsZeroKeys(): void
    {
        $client = $this->client();

        try {
            $client->users->bulkChannelPermissions(7, [1, 2], []);
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            self::assertMatchesRegularExpression('/exactly one of/', $e->getMessage());
        }
        self::assertCount(0, $this->http->calls, 'must not have issued the request');
    }

    public function testUsersSystemPermissions(): void
    {
        $client = $this->client();

        $client->users->systemPermissions(7);
        self::assertSame('GET', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7/system_permissions', $this->http->last()['path']);
    }

    public function testUsersUpdateSystemPermissions(): void
    {
        $client = $this->client();

        $client->users->updateSystemPermissions(7, ['user_management' => true]);
        self::assertSame('PATCH', $this->http->last()['method']);
        self::assertSame('/api/v1/users/7/system_permissions', $this->http->last()['path']);
        self::assertSame(['permissions' => ['user_management' => true]], $this->http->last()['body']);
    }
}
