\set ON_ERROR_STOP on
BEGIN;

GRANT USAGE ON SCHEMA public TO :"app_role", :"work_role";

GRANT SELECT ON environment_checks, categories, titles, seasons, episodes, category_title,
    media_versions, art_contents, caption_tracks, pending_publications, ingestions, users, editorial_invites, vod_events
    TO :"app_role";
GRANT INSERT, UPDATE, DELETE ON titles, seasons, episodes, category_title, media_versions, art_contents,
    caption_tracks, pending_publications, ingestions TO :"app_role";
GRANT INSERT, UPDATE ON users, editorial_invites TO :"app_role";
GRANT INSERT, DELETE ON vod_events TO :"app_role";
GRANT INSERT (actor_id, action, resource, details, occurred_at) ON audit_events TO :"app_role";
GRANT SELECT, INSERT, UPDATE (time_step, used_at) ON authenticator_steps TO :"app_role";
GRANT USAGE ON SEQUENCE seasons_id_seq, users_id_seq, editorial_invites_id_seq, audit_events_id_seq TO :"app_role";

GRANT SELECT ON titles, seasons, episodes, category_title, media_versions, art_contents, caption_tracks,
    pending_publications, ingestions, vod_events, users TO :"work_role";
GRANT UPDATE ON titles, episodes, media_versions, pending_publications, ingestions, vod_events TO :"work_role";
GRANT UPDATE (updated_at) ON users TO :"work_role";
GRANT DELETE ON pending_publications TO :"work_role";
GRANT INSERT (actor_id, action, resource, details, occurred_at) ON audit_events TO :"work_role";
GRANT INSERT ON failed_jobs TO :"work_role";
GRANT SELECT (id) ON failed_jobs TO :"work_role";
GRANT SELECT (used_at), DELETE ON authenticator_steps TO :"work_role";
GRANT USAGE ON SEQUENCE audit_events_id_seq, failed_jobs_id_seq TO :"work_role";

COMMIT;
