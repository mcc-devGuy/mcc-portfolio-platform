<?php

declare(strict_types=1);

/**
 * Disposable-MySQL integration smoke test for organisation isolation.
 *
 * The CI workflow runs this only against its ephemeral MySQL service.
 * All inserted records are rolled back before exit.
 */

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$db = new mysqli(
    getenv('DB_HOST') ?: '127.0.0.1',
    getenv('DB_USER') ?: 'ci',
    getenv('DB_PASSWORD') ?: 'ci',
    getenv('DB_NAME') ?: 'mcc_platform_test'
);
$db->set_charset('utf8mb4');
$db->begin_transaction();

try {
    $suffix = bin2hex(random_bytes(5));
    $now = date('Y-m-d H:i:s');

    $db->query(
        "INSERT INTO platform_users (email, email_normalized, account_status, created_at)
         VALUES ('tenant-a-{$suffix}@example.test', 'tenant-a-{$suffix}@example.test', 'active', '{$now}')"
    );
    $userA = (int) $db->insert_id;

    $db->query(
        "INSERT INTO platform_users (email, email_normalized, account_status, created_at)
         VALUES ('tenant-b-{$suffix}@example.test', 'tenant-b-{$suffix}@example.test', 'active', '{$now}')"
    );
    $userB = (int) $db->insert_id;

    $db->query(
        "INSERT INTO organisations (organisation_type, legal_name, display_name, organisation_status, created_at)
         VALUES ('business', 'Tenant A {$suffix}', 'Tenant A {$suffix}', 'active', '{$now}')"
    );
    $organisationA = (int) $db->insert_id;

    $db->query(
        "INSERT INTO organisations (organisation_type, legal_name, display_name, organisation_status, created_at)
         VALUES ('business', 'Tenant B {$suffix}', 'Tenant B {$suffix}', 'active', '{$now}')"
    );
    $organisationB = (int) $db->insert_id;

    foreach ([[$organisationA, $userA], [$organisationB, $userB]] as [$organisationId, $userId]) {
        $db->query(
            "INSERT INTO organisation_memberships
                (organisation_id, user_id, membership_status, joined_at, created_at)
             VALUES ({$organisationId}, {$userId}, 'active', '{$now}', '{$now}')"
        );
    }

    $productResult = $db->query("SELECT id FROM products WHERE product_key = 'fristenpilot' LIMIT 1");
    $product = $productResult->fetch_assoc();
    if (!$product) {
        throw new RuntimeException('Seeded FristenPilot product was not found.');
    }
    $productId = (int) $product['id'];

    $localeResult = $db->query("SELECT id FROM ref_locales WHERE code = 'de' LIMIT 1");
    $locale = $localeResult->fetch_assoc();
    if (!$locale) {
        throw new RuntimeException('Seeded German locale was not found.');
    }
    $localeId = (int) $locale['id'];

    $db->query(
        "INSERT INTO assessment_templates (product_id, template_key, name, status, created_at, updated_at)
         VALUES ({$productId}, 'tenant-smoke-{$suffix}', 'Tenant smoke test', 'active', '{$now}', '{$now}')"
    );
    $templateId = (int) $db->insert_id;

    $db->query(
        "INSERT INTO assessment_template_versions (template_id, version, definition_json, created_at)
         VALUES ({$templateId}, '1.0.0', '{}', '{$now}')"
    );
    $templateVersionId = (int) $db->insert_id;

    $db->query(
        "INSERT INTO assessments
            (organisation_id, created_by_user_id, product_id, template_version_id, locale_id,
             assessment_status, started_at, created_at, updated_at)
         VALUES
            ({$organisationA}, {$userA}, {$productId}, {$templateVersionId}, {$localeId},
             'in_progress', '{$now}', '{$now}', '{$now}')"
    );
    $assessmentA = (int) $db->insert_id;

    // A valid same-tenant answer must succeed.
    $db->query(
        "INSERT INTO assessment_answers
            (organisation_id, assessment_id, question_key, answer_json, answered_by_user_id, created_at, updated_at)
         VALUES
            ({$organisationA}, {$assessmentA}, 'same-tenant', '{}', {$userA}, '{$now}', '{$now}')"
    );

    // A user in tenant B must not attach an answer to tenant A's assessment.
    $crossTenantAssessmentRejected = false;
    try {
        $db->query(
            "INSERT INTO assessment_answers
                (organisation_id, assessment_id, question_key, answer_json, answered_by_user_id, created_at, updated_at)
             VALUES
                ({$organisationB}, {$assessmentA}, 'cross-tenant', '{}', {$userB}, '{$now}', '{$now}')"
        );
    } catch (mysqli_sql_exception $exception) {
        $crossTenantAssessmentRejected = true;
    }

    $db->query(
        "INSERT INTO courses (course_key, course_type, status, default_locale_id, created_at, updated_at)
         VALUES ('tenant-smoke-{$suffix}', 'self_paced', 'draft', {$localeId}, '{$now}', '{$now}')"
    );
    $courseId = (int) $db->insert_id;

    // A valid same-tenant course enrolment must succeed.
    $db->query(
        "INSERT INTO course_enrolments
            (organisation_id, course_id, user_id, enrolment_status, enrolled_at, created_at)
         VALUES
            ({$organisationA}, {$courseId}, {$userA}, 'active', '{$now}', '{$now}')"
    );

    // Tenant B's user must not be enrolled through tenant A's workspace.
    $crossTenantMembershipRejected = false;
    try {
        $db->query(
            "INSERT INTO course_enrolments
                (organisation_id, course_id, user_id, enrolment_status, enrolled_at, created_at)
             VALUES
                ({$organisationA}, {$courseId}, {$userB}, 'active', '{$now}', '{$now}')"
        );
    } catch (mysqli_sql_exception $exception) {
        $crossTenantMembershipRejected = true;
    }

    if (!$crossTenantAssessmentRejected || !$crossTenantMembershipRejected) {
        throw new RuntimeException('A cross-tenant write was not rejected by the database constraints.');
    }

    echo "Tenant isolation smoke test passed: valid same-tenant writes succeeded and cross-tenant writes were rejected.\n";
} finally {
    $db->rollback();
    $db->close();
}
