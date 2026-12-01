<?php

function lock_user_administration($actorId)
{
    // Serialize account changes and recheck the administrator after taking the lock.
    query("SELECT code FROM access_features WHERE code = 'users.manage' FOR UPDATE");
    $current = user_identity($actorId);
    if (!$current || !$current['active'] || !feature_allows($current, 'users.manage')) {
        throw new UnexpectedValueException('Akses pengelolaan pengguna sudah dicabut.');
    }
    return $current;
}

function lock_user_revision($id, $revision)
{
    $existing = query('SELECT u.id_user, COALESCE(p.revision, 0) AS revision, p.deleted_at
        FROM `user` u LEFT JOIN user_access_profiles p ON p.user_id = u.id_user
        WHERE u.id_user = ? FOR UPDATE', array($id))->fields;
    if (!$existing || $existing['deleted_at'] !== null || (string) $existing['revision'] !== $revision) {
        throw new DomainException('Data pengguna telah berubah atau dihapus. Muat ulang daftar pengguna.');
    }
}

function delete_user_account($actorId, $id, $revision)
{
    if ((string) $actorId === $id) {
        throw new UnexpectedValueException('Anda tidak dapat menghapus akun sendiri.');
    }
    db_transaction(function () use ($actorId, $id, $revision) {
        lock_user_administration($actorId);
        lock_user_revision($id, $revision);
        query('INSERT INTO user_access_profiles (user_id, active, deleted_at) VALUES (?, 0, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE active = 0, deleted_at = CURRENT_TIMESTAMP, revision = revision + 1', array($id));
        audit($actorId, 'USER_DELETE', $id);
    });
}
