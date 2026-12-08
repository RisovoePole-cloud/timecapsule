<?php
// Publishing events to Amazon SNS.
//
// The web request only publishes an event and answers the user at once. The slow work
// (e-mail, notification row) is done later by the timecapsule-dev-mailer Lambda function,
// which receives the event through the SQS queue subscribed to the topic.
// No AWS keys are needed: the SDK uses the credentials of the instance role.

require_once ROOT_DIR . '/vendor/autoload.php';

use Aws\Exception\AwsException;
use Aws\Sns\SnsClient;

function sns_client(): SnsClient
{
    static $client = null;
    if ($client === null) {
        $client = new SnsClient([
            'version' => 'latest',
            'region' => config('AWS_REGION', 'eu-central-1'),
        ]);
    }
    return $client;
}

// Publish "capsule.sealed". The event carries only ids: the Lambda reads the title,
// the recipient and the opening time from the database itself.
// Returns false (and writes to the error log) if the event could not be published.
function publish_capsule_sealed(array $capsule): bool
{
    $topicArn = config('SNS_TOPIC_ARN', '');
    if ($topicArn === '') {
        error_log('SNS_TOPIC_ARN is not configured, capsule.sealed was not published.');
        return false;
    }

    $event = [
        'event' => 'capsule.sealed',
        'event_id' => 'capsule.sealed:' . (int) $capsule['id'],
        'capsule_id' => (int) $capsule['id'],
        'occurred_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ];

    try {
        sns_client()->publish([
            'TopicArn' => $topicArn,
            'Message' => json_encode($event, JSON_THROW_ON_ERROR),
            'MessageAttributes' => [
                'event' => ['DataType' => 'String', 'StringValue' => 'capsule.sealed'],
            ],
        ]);
    } catch (AwsException $e) {
        error_log('Could not publish capsule.sealed: ' . $e->getAwsErrorMessage());
        return false;
    }

    return true;
}
