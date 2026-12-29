--
-- PostgreSQL database dump
--


-- Dumped from database version 17.12 (Debian 17.12-0+deb13u1)
-- Dumped by pg_dump version 17.12 (Debian 17.12-0+deb13u1)

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
-- SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: account_notes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.account_notes (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    account_id character(26) NOT NULL,
    target_account_id character(26) NOT NULL,
    comment character varying
);


--
-- Name: account_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.account_settings (
    account_id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    sensitive boolean DEFAULT false NOT NULL,
    language character varying DEFAULT 'en'::character varying NOT NULL,
    status_content_type character varying,
    theme character varying,
    custom_css character varying,
    enable_rss boolean DEFAULT false NOT NULL,
    hide_collections boolean DEFAULT false NOT NULL,
    interaction_policy_direct jsonb,
    interaction_policy_mutuals_only jsonb,
    interaction_policy_followers_only jsonb,
    interaction_policy_unlocked jsonb,
    interaction_policy_public jsonb,
    privacy smallint DEFAULT 3 NOT NULL,
    web_layout smallint DEFAULT 1 NOT NULL,
    web_include_boosts boolean DEFAULT false NOT NULL
);


--
-- Name: account_stats; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.account_stats (
    account_id character(26) NOT NULL,
    regenerated_at timestamp with time zone,
    followers_count bigint NOT NULL,
    following_count bigint NOT NULL,
    follow_requests_count bigint NOT NULL,
    statuses_count bigint NOT NULL,
    statuses_pinned_count bigint NOT NULL,
    last_status_at timestamp with time zone
);


--
-- Name: account_to_emojis; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.account_to_emojis (
    account_id character(26) NOT NULL,
    emoji_id character(26) NOT NULL
);


--
-- Name: accounts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.accounts (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    fetched_at timestamp with time zone,
    username character varying NOT NULL,
    domain character varying,
    avatar_media_attachment_id character(26),
    avatar_remote_url character varying,
    header_media_attachment_id character(26),
    header_remote_url character varying,
    display_name character varying,
    emojis character varying[],
    fields jsonb,
    fields_raw jsonb,
    note character varying,
    note_raw character varying,
    memorialized_at timestamp with time zone,
    also_known_as_uris character varying[],
    moved_to_uri character varying,
    move_id character(26),
    locked boolean DEFAULT true NOT NULL,
    discoverable boolean DEFAULT false NOT NULL,
    uri character varying NOT NULL,
    url character varying,
    inbox_uri character varying,
    shared_inbox_uri character varying,
    outbox_uri character varying,
    following_uri character varying,
    followers_uri character varying,
    featured_collection_uri character varying,
    actor_type smallint NOT NULL,
    private_key jsonb,
    public_key jsonb NOT NULL,
    public_key_uri character varying NOT NULL,
    public_key_expires_at timestamp with time zone,
    sensitized_at timestamp with time zone,
    silenced_at timestamp with time zone,
    suspended_at timestamp with time zone,
    suspension_origin character(26),
    hides_to_public_from_unauthed_web boolean DEFAULT false NOT NULL,
    hides_cc_public_from_unauthed_web boolean DEFAULT true NOT NULL,
    indexable boolean DEFAULT false NOT NULL
);


--
-- Name: admin_actions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.admin_actions (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    completed_at timestamp with time zone,
    target_category smallint NOT NULL,
    target_id character varying NOT NULL,
    type smallint NOT NULL,
    account_id character(26) NOT NULL,
    text character varying,
    send_email boolean DEFAULT false NOT NULL,
    reports character varying[],
    errors character varying[]
);


--
-- Name: advanced_migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.advanced_migrations (
    id character varying NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    state_json bytea,
    finished boolean DEFAULT false NOT NULL
);


--
-- Name: applications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.applications (
    id character(26) NOT NULL,
    name character varying NOT NULL,
    website character varying,
    redirect_uris character varying[],
    client_id character(26) NOT NULL,
    client_secret character varying NOT NULL,
    scopes character varying NOT NULL,
    managed_by_user_id character(26)
);


--
-- Name: blocks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.blocks (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    uri character varying NOT NULL,
    account_id character(26) NOT NULL,
    target_account_id character(26) NOT NULL
);


--
-- Name: bun_migration_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bun_migration_locks (
    id bigint NOT NULL,
    table_name character varying
);


--
-- Name: bun_migration_locks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bun_migration_locks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bun_migration_locks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bun_migration_locks_id_seq OWNED BY public.bun_migration_locks.id;


--
-- Name: bun_migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bun_migrations (
    id bigint NOT NULL,
    name character varying,
    group_id bigint,
    migrated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: bun_migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bun_migrations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bun_migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bun_migrations_id_seq OWNED BY public.bun_migrations.id;


--
-- Name: conversation_to_statuses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.conversation_to_statuses (
    conversation_id character(26) NOT NULL,
    status_id character(26) NOT NULL
);


--
-- Name: conversations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.conversations (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    account_id character(26) NOT NULL,
    other_account_ids character varying[],
    other_accounts_key character varying NOT NULL,
    thread_id character(26) NOT NULL,
    last_status_id character(26) NOT NULL,
    read boolean DEFAULT false
);


--
-- Name: denied_users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.denied_users (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    email character varying NOT NULL,
    username character varying NOT NULL,
    sign_up_ip bytea,
    invite_id character(26),
    locale character varying,
    created_by_application_id character(26),
    sign_up_reason character varying,
    private_comment character varying,
    send_email boolean DEFAULT false NOT NULL,
    message character varying
);


--
-- Name: domain_allows; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.domain_allows (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    domain character varying NOT NULL,
    created_by_account_id character(26) NOT NULL,
    private_comment character varying,
    public_comment character varying,
    obfuscate boolean DEFAULT false NOT NULL,
    subscription_id character(26)
);


--
-- Name: domain_blocks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.domain_blocks (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    domain character varying NOT NULL,
    created_by_account_id character(26) NOT NULL,
    private_comment character varying,
    public_comment character varying,
    obfuscate boolean DEFAULT false,
    subscription_id character(26)
);


--
-- Name: domain_limits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.domain_limits (
    id character(26) NOT NULL,
    domain character varying NOT NULL,
    created_by_account_id character(26) NOT NULL,
    private_comment character varying,
    public_comment character varying,
    media_policy smallint DEFAULT 1 NOT NULL,
    follows_policy smallint DEFAULT 1 NOT NULL,
    statuses_policy smallint DEFAULT 1 NOT NULL,
    accounts_policy smallint DEFAULT 1 NOT NULL,
    content_warning character varying
);


--
-- Name: domain_permission_drafts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.domain_permission_drafts (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    permission_type smallint NOT NULL,
    domain character varying NOT NULL,
    created_by_account_id character(26) NOT NULL,
    private_comment character varying,
    public_comment character varying,
    obfuscate boolean DEFAULT false NOT NULL,
    subscription_id character(26)
);


--
-- Name: domain_permission_excludes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.domain_permission_excludes (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    domain character varying NOT NULL,
    created_by_account_id character(26) NOT NULL,
    private_comment character varying
);


--
-- Name: domain_permission_subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.domain_permission_subscriptions (
    id character(26) NOT NULL,
    priority smallint,
    title character varying,
    permission_type smallint NOT NULL,
    as_draft boolean DEFAULT true NOT NULL,
    adopt_orphans boolean DEFAULT false NOT NULL,
    created_by_account_id character(26) NOT NULL,
    uri character varying NOT NULL,
    content_type smallint NOT NULL,
    fetch_username character varying,
    fetch_password character varying,
    fetched_at timestamp with time zone,
    successfully_fetched_at timestamp with time zone,
    last_modified timestamp with time zone,
    etag character varying,
    error character varying,
    remove_retracted boolean DEFAULT true NOT NULL
);


--
-- Name: email_domain_blocks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.email_domain_blocks (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    domain character varying NOT NULL,
    created_by_account_id character(26) NOT NULL
);


--
-- Name: emoji_categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.emoji_categories (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    name character varying NOT NULL
);


--
-- Name: emojis; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.emojis (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    shortcode character varying NOT NULL,
    domain character varying,
    image_remote_url character varying,
    image_static_remote_url character varying,
    image_url character varying,
    image_static_url character varying,
    image_path character varying NOT NULL,
    image_static_path character varying NOT NULL,
    image_content_type character varying NOT NULL,
    image_static_content_type character varying NOT NULL,
    image_file_size bigint NOT NULL,
    image_static_file_size bigint NOT NULL,
    image_updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    disabled boolean DEFAULT false NOT NULL,
    uri character varying NOT NULL,
    visible_in_picker boolean DEFAULT true NOT NULL,
    category_id character(26),
    error integer DEFAULT 0 NOT NULL
);


--
-- Name: federation_errors; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.federation_errors (
    id character(26) NOT NULL,
    instance_id character(26) NOT NULL,
    type smallint NOT NULL,
    error character varying NOT NULL
);


--
-- Name: filter_keywords; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.filter_keywords (
    id character(26) NOT NULL,
    filter_id character(26) NOT NULL,
    keyword character varying NOT NULL,
    whole_word boolean DEFAULT false NOT NULL
);


--
-- Name: filter_statuses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.filter_statuses (
    id character(26) NOT NULL,
    filter_id character(26) NOT NULL,
    status_id character(26) NOT NULL
);


--
-- Name: filters; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.filters (
    id character(26) NOT NULL,
    expires_at timestamp with time zone,
    account_id character(26) NOT NULL,
    title character varying NOT NULL,
    contexts smallint DEFAULT 0 NOT NULL,
    action smallint DEFAULT 0 NOT NULL,
    keywords character varying[],
    statuses character varying[]
);


--
-- Name: follow_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.follow_requests (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    uri character varying NOT NULL,
    account_id character(26) NOT NULL,
    target_account_id character(26) NOT NULL,
    show_reblogs boolean DEFAULT true,
    notify boolean DEFAULT false
);


--
-- Name: followed_tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.followed_tags (
    account_id character(26) NOT NULL,
    tag_id character(26) NOT NULL
);


--
-- Name: follows; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.follows (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    uri character varying NOT NULL,
    account_id character(26) NOT NULL,
    target_account_id character(26) NOT NULL,
    show_reblogs boolean DEFAULT true,
    notify boolean DEFAULT false
);


--
-- Name: header_filter_allows; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.header_filter_allows (
    id character(26) NOT NULL,
    header character varying NOT NULL,
    regex character varying NOT NULL,
    author_id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: header_filter_blocks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.header_filter_blocks (
    id character(26) NOT NULL,
    header character varying NOT NULL,
    regex character varying NOT NULL,
    author_id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: instance_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.instance_settings (
    id character(26) NOT NULL,
    title character varying,
    short_description character varying,
    short_description_text character varying,
    description character varying,
    description_text character varying,
    custom_css character varying,
    terms character varying,
    terms_text character varying,
    contact_email character varying,
    contact_account_username character varying,
    contact_account_id character(26)
);


--
-- Name: instances; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.instances (
    id character(26) NOT NULL,
    domain character varying NOT NULL,
    software character varying,
    latest_successful_delivery timestamp with time zone
);


--
-- Name: interaction_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.interaction_requests (
    id character(26) NOT NULL,
    target_status_id character(26) NOT NULL,
    target_account_id character(26) NOT NULL,
    interacting_account_id character(26) NOT NULL,
    interaction_request_uri character varying NOT NULL,
    interaction_uri character varying NOT NULL,
    interaction_type smallint NOT NULL,
    polite boolean DEFAULT false NOT NULL,
    accepted_at timestamp with time zone,
    rejected_at timestamp with time zone,
    response_uri character varying,
    authorization_uri character varying
);


--
-- Name: list_entries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.list_entries (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    list_id character(26) NOT NULL,
    follow_id character(26) NOT NULL
);


--
-- Name: lists; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lists (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    title character varying NOT NULL,
    account_id character(26) NOT NULL,
    replies_policy character varying DEFAULT 'followed'::character varying NOT NULL,
    exclusive boolean DEFAULT false NOT NULL
);


--
-- Name: markers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.markers (
    account_id character(26) NOT NULL,
    name character varying NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    version bigint DEFAULT 0 NOT NULL,
    last_read_id character(26) NOT NULL
);


--
-- Name: media_attachments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.media_attachments (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    status_id character(26),
    url character varying,
    remote_url character varying,
    original_width bigint,
    original_height bigint,
    original_size bigint,
    original_aspect double precision,
    small_width bigint,
    small_height bigint,
    small_size bigint,
    small_aspect double precision,
    focus_x real,
    focus_y real,
    account_id character(26) NOT NULL,
    description character varying,
    scheduled_status_id character(26),
    blurhash character varying,
    file_path character varying NOT NULL,
    file_content_type character varying NOT NULL,
    file_file_size bigint NOT NULL,
    thumbnail_path character varying NOT NULL,
    thumbnail_content_type character varying NOT NULL,
    thumbnail_file_size bigint NOT NULL,
    thumbnail_url character varying,
    thumbnail_remote_url character varying,
    avatar boolean DEFAULT false NOT NULL,
    header boolean DEFAULT false NOT NULL,
    original_duration real,
    original_framerate real,
    original_bitrate integer,
    type integer DEFAULT 0 NOT NULL,
    error integer DEFAULT 0 NOT NULL
);


--
-- Name: mentions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.mentions (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    status_id character(26) NOT NULL,
    origin_account_id character(26) NOT NULL,
    origin_account_uri character varying NOT NULL,
    target_account_id character(26) NOT NULL,
    silent boolean DEFAULT false NOT NULL
);


--
-- Name: moves; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.moves (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    attempted_at timestamp with time zone,
    succeeded_at timestamp with time zone,
    origin_uri character varying NOT NULL,
    target_uri character varying NOT NULL,
    uri character varying NOT NULL
);


--
-- Name: notifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notifications (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    target_account_id character(26) NOT NULL,
    origin_account_id character(26) NOT NULL,
    status_id character(26),
    read boolean DEFAULT false NOT NULL,
    notification_type smallint DEFAULT 0 NOT NULL
);


--
-- Name: poll_votes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.poll_votes (
    id character(26) NOT NULL,
    choices jsonb NOT NULL,
    account_id character(26) NOT NULL,
    poll_id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: polls; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.polls (
    id character(26) NOT NULL,
    multiple boolean DEFAULT false NOT NULL,
    hide_counts boolean DEFAULT false NOT NULL,
    options jsonb NOT NULL,
    votes jsonb NOT NULL,
    voters bigint NOT NULL,
    status_id character(26) NOT NULL,
    closed_at timestamp with time zone,
    expires_at timestamp with time zone
);


--
-- Name: relay_matchers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.relay_matchers (
    id character(26) NOT NULL,
    relay_id character(26) NOT NULL,
    flags smallint DEFAULT 0 NOT NULL,
    keyword character varying NOT NULL
);


--
-- Name: relay_pushes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.relay_pushes (
    id character(26) NOT NULL,
    account_id character(26) NOT NULL,
    relay_actor_uri character varying NOT NULL,
    flags smallint DEFAULT 2 NOT NULL,
    matchers character varying[]
);


--
-- Name: relay_subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.relay_subscriptions (
    id character(26) NOT NULL,
    account_id character(26) NOT NULL,
    relay_actor_uri character varying NOT NULL,
    flags smallint DEFAULT 2 NOT NULL,
    matchers character varying[]
);


--
-- Name: reports; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.reports (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    uri character varying NOT NULL,
    account_id character(26) NOT NULL,
    target_account_id character(26) NOT NULL,
    comment character varying,
    statuses character varying[],
    rules character varying[],
    forwarded boolean DEFAULT false NOT NULL,
    action_taken character varying,
    action_taken_at timestamp with time zone,
    action_taken_by_account_id character(26)
);


--
-- Name: router_sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.router_sessions (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    auth bytea NOT NULL,
    crypt bytea NOT NULL
);


--
-- Name: rules; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.rules (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    text character varying,
    "order" bigint NOT NULL,
    deleted boolean DEFAULT false NOT NULL
);


--
-- Name: scheduled_statuses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.scheduled_statuses (
    id character(26) NOT NULL,
    account_id character(26) NOT NULL,
    scheduled_at timestamp with time zone NOT NULL,
    text character varying,
    poll_options character varying[],
    poll_expires_in bigint,
    poll_multiple boolean DEFAULT false NOT NULL,
    poll_hide_totals boolean DEFAULT false NOT NULL,
    attachments character varying[],
    sensitive boolean DEFAULT false NOT NULL,
    spoiler_text character varying,
    visibility smallint NOT NULL,
    in_reply_to_id character(26),
    language character varying,
    application_id character(26),
    local_only boolean DEFAULT false NOT NULL,
    content_type character varying,
    interaction_policy jsonb,
    idempotency character varying
);


--
-- Name: sin_bin_statuses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sin_bin_statuses (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    uri character varying NOT NULL,
    url character varying,
    domain character varying,
    account_uri character varying NOT NULL,
    in_reply_to_uri character varying,
    content character varying,
    attachment_links character varying[],
    mention_target_ur_is character varying[],
    emoji_links character varying[],
    poll_options character varying[],
    content_warning character varying,
    sensitive boolean DEFAULT false NOT NULL,
    language character varying,
    activity_streams_type character varying NOT NULL,
    visibility smallint DEFAULT 0 NOT NULL
);


--
-- Name: status_bookmarks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.status_bookmarks (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    account_id character(26) NOT NULL,
    target_account_id character(26) NOT NULL,
    status_id character(26) NOT NULL
);


--
-- Name: status_edits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.status_edits (
    id character(26) NOT NULL,
    content character varying,
    content_warning character varying,
    text character varying,
    language character varying,
    sensitive boolean DEFAULT false NOT NULL,
    attachments character varying[],
    attachment_descriptions character varying[],
    poll_options character varying[],
    poll_votes bigint[],
    status_id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    content_type smallint
);


--
-- Name: status_faves; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.status_faves (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    account_id character(26) NOT NULL,
    target_account_id character(26) NOT NULL,
    status_id character(26) NOT NULL,
    uri character varying NOT NULL,
    pending_approval boolean DEFAULT false NOT NULL,
    approved_by_uri character varying
);


--
-- Name: status_pins; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.status_pins (
    status_id character(26) NOT NULL,
    account_id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: status_to_emojis; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.status_to_emojis (
    status_id character(26) NOT NULL,
    emoji_id character(26) NOT NULL
);


--
-- Name: status_to_tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.status_to_tags (
    status_id character(26) NOT NULL,
    tag_id character(26) NOT NULL
);


--
-- Name: statuses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.statuses (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    uri character varying NOT NULL,
    url character varying,
    content character varying,
    attachments character varying[],
    tags character varying[],
    mentions character varying[],
    emojis character varying[],
    account_id character(26) NOT NULL,
    account_uri character varying NOT NULL,
    in_reply_to_id character(26),
    in_reply_to_uri character varying,
    in_reply_to_account_id character(26),
    boost_of_id character(26),
    boost_of_account_id character(26),
    content_warning character varying,
    language character varying,
    created_with_application_id character(26),
    activity_streams_type character varying NOT NULL,
    text character varying,
    fetched_at timestamp with time zone,
    poll_id character(26),
    interaction_policy jsonb,
    approved_by_uri character varying,
    edits character varying[],
    visibility smallint DEFAULT 0 NOT NULL,
    edited_at timestamp with time zone,
    content_type smallint,
    content_warning_text character varying,
    thread_id character(26) DEFAULT '00000000000000000000000000'::bpchar NOT NULL,
    flags smallint DEFAULT 0 NOT NULL
);


--
-- Name: statuses_local_count_view; Type: VIEW; Schema: public; Owner: -
--

CREATE VIEW public.statuses_local_count_view AS
 SELECT count(1) AS count
   FROM public.statuses
  WHERE ((((flags)::integer & 8) <> 0) AND (((flags)::integer & 32) = 0) AND (((flags)::integer & 2) = 0) AND (visibility = ANY (ARRAY[2, 3, 4, 5])));


--
-- Name: tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tags (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    name character varying NOT NULL,
    useable boolean DEFAULT true NOT NULL,
    listable boolean DEFAULT true NOT NULL
);


--
-- Name: thread_mutes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.thread_mutes (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    thread_id character(26) NOT NULL,
    account_id character(26) NOT NULL
);


--
-- Name: threads; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.threads (
    id character(26) NOT NULL
);


--
-- Name: tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tokens (
    id character(26) NOT NULL,
    last_used timestamp with time zone,
    client_id character(26) NOT NULL,
    user_id character(26),
    redirect_uri character varying NOT NULL,
    scope character varying DEFAULT 'read'::character varying NOT NULL,
    code character varying DEFAULT ''::character varying NOT NULL,
    code_challenge character varying,
    code_challenge_method character varying,
    code_create_at timestamp with time zone,
    code_expires_at timestamp with time zone,
    access character varying DEFAULT ''::character varying NOT NULL,
    access_create_at timestamp with time zone,
    access_expires_at timestamp with time zone,
    refresh character varying DEFAULT ''::character varying NOT NULL,
    refresh_create_at timestamp with time zone,
    refresh_expires_at timestamp with time zone,
    name character varying
);


--
-- Name: tombstones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tombstones (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    domain character varying NOT NULL,
    uri character varying NOT NULL
);


--
-- Name: user_mutes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_mutes (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    expires_at timestamp with time zone,
    account_id character(26) NOT NULL,
    target_account_id character(26) NOT NULL,
    notifications boolean DEFAULT false NOT NULL
);


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id character(26) NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    email character varying,
    account_id character(26) NOT NULL,
    encrypted_password character varying NOT NULL,
    sign_up_ip bytea,
    invite_id character(26),
    locale character varying,
    created_by_application_id character(26),
    last_emailed_at timestamp with time zone,
    confirmation_token character varying,
    confirmation_sent_at timestamp with time zone,
    confirmed_at timestamp with time zone,
    unconfirmed_email character varying,
    moderator boolean DEFAULT false NOT NULL,
    admin boolean DEFAULT false NOT NULL,
    disabled boolean DEFAULT false NOT NULL,
    approved boolean DEFAULT false NOT NULL,
    reset_password_token character varying,
    reset_password_sent_at timestamp with time zone,
    external_id text,
    reason text,
    two_factor_secret character varying,
    two_factor_backups character varying[],
    two_factor_enabled_at timestamp with time zone
);


--
-- Name: vapid_key_pairs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vapid_key_pairs (
    id bigint NOT NULL,
    public character varying NOT NULL,
    private character varying NOT NULL
);


--
-- Name: web_push_subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.web_push_subscriptions (
    id character(26) NOT NULL,
    account_id character(26) NOT NULL,
    token_id character(26) NOT NULL,
    endpoint character varying NOT NULL,
    auth character varying NOT NULL,
    p256dh character varying NOT NULL,
    notification_flags bigint NOT NULL,
    policy smallint DEFAULT 1 NOT NULL
);


--
-- Name: worker_tasks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.worker_tasks (
    id bigint NOT NULL,
    worker_type smallint NOT NULL,
    task_data bytea NOT NULL,
    created_at timestamp with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: worker_tasks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.worker_tasks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: worker_tasks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.worker_tasks_id_seq OWNED BY public.worker_tasks.id;


--
-- Name: bun_migration_locks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bun_migration_locks ALTER COLUMN id SET DEFAULT nextval('public.bun_migration_locks_id_seq'::regclass);


--
-- Name: bun_migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bun_migrations ALTER COLUMN id SET DEFAULT nextval('public.bun_migrations_id_seq'::regclass);


--
-- Name: worker_tasks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.worker_tasks ALTER COLUMN id SET DEFAULT nextval('public.worker_tasks_id_seq'::regclass);


--
-- Name: account_notes account_notes_account_id_target_account_id_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_notes
    ADD CONSTRAINT account_notes_account_id_target_account_id_uniq UNIQUE (account_id, target_account_id);


--
-- Name: account_notes account_notes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_notes
    ADD CONSTRAINT account_notes_pkey PRIMARY KEY (id);


--
-- Name: account_settings account_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_settings
    ADD CONSTRAINT account_settings_pkey PRIMARY KEY (account_id);


--
-- Name: account_stats account_stats_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_stats
    ADD CONSTRAINT account_stats_pkey PRIMARY KEY (account_id);


--
-- Name: account_to_emojis accountemoji; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_to_emojis
    ADD CONSTRAINT accountemoji UNIQUE (account_id, emoji_id);


--
-- Name: accounts accounts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.accounts
    ADD CONSTRAINT accounts_pkey UNIQUE (id);


--
-- Name: accounts accounts_public_key_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.accounts
    ADD CONSTRAINT accounts_public_key_uri_key UNIQUE (public_key_uri);


--
-- Name: accounts accounts_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.accounts
    ADD CONSTRAINT accounts_uri_key UNIQUE (uri);


--
-- Name: accounts accounts_username_domain_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.accounts
    ADD CONSTRAINT accounts_username_domain_uniq UNIQUE (username, domain);


--
-- Name: admin_actions admin_actions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admin_actions
    ADD CONSTRAINT admin_actions_pkey PRIMARY KEY (id);


--
-- Name: advanced_migrations advanced_migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.advanced_migrations
    ADD CONSTRAINT advanced_migrations_pkey PRIMARY KEY (id);


--
-- Name: applications applications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.applications
    ADD CONSTRAINT applications_pkey PRIMARY KEY (id);


--
-- Name: blocks blocks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.blocks
    ADD CONSTRAINT blocks_pkey PRIMARY KEY (id);


--
-- Name: blocks blocks_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.blocks
    ADD CONSTRAINT blocks_uri_key UNIQUE (uri);


--
-- Name: blocks blocksrctarget; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.blocks
    ADD CONSTRAINT blocksrctarget UNIQUE (account_id, target_account_id);


--
-- Name: bun_migration_locks bun_migration_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bun_migration_locks
    ADD CONSTRAINT bun_migration_locks_pkey PRIMARY KEY (id);


--
-- Name: bun_migration_locks bun_migration_locks_table_name_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bun_migration_locks
    ADD CONSTRAINT bun_migration_locks_table_name_key UNIQUE (table_name);


--
-- Name: bun_migrations bun_migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bun_migrations
    ADD CONSTRAINT bun_migrations_pkey PRIMARY KEY (id);


--
-- Name: conversation_to_statuses conversation_to_statuses_conversation_id_status_id_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversation_to_statuses
    ADD CONSTRAINT conversation_to_statuses_conversation_id_status_id_uniq UNIQUE (conversation_id, status_id);


--
-- Name: conversations conversations_account_id_last_status_id_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT conversations_account_id_last_status_id_uniq UNIQUE (account_id, last_status_id);


--
-- Name: conversations conversations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT conversations_pkey PRIMARY KEY (id);


--
-- Name: conversations conversations_thread_id_account_id_other_accounts_key_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT conversations_thread_id_account_id_other_accounts_key_uniq UNIQUE (account_id, other_accounts_key, thread_id);


--
-- Name: denied_users denied_users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.denied_users
    ADD CONSTRAINT denied_users_pkey PRIMARY KEY (id);


--
-- Name: domain_allows domain_allows_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_allows
    ADD CONSTRAINT domain_allows_pkey PRIMARY KEY (id);


--
-- Name: domain_blocks domain_blocks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_blocks
    ADD CONSTRAINT domain_blocks_pkey PRIMARY KEY (id);


--
-- Name: domain_limits domain_limits_domain_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_limits
    ADD CONSTRAINT domain_limits_domain_key UNIQUE (domain);


--
-- Name: domain_limits domain_limits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_limits
    ADD CONSTRAINT domain_limits_pkey PRIMARY KEY (id);


--
-- Name: domain_permission_drafts domain_permission_drafts_permission_type_domain_subscription_id; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_permission_drafts
    ADD CONSTRAINT domain_permission_drafts_permission_type_domain_subscription_id UNIQUE (permission_type, domain, subscription_id);


--
-- Name: domain_permission_drafts domain_permission_drafts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_permission_drafts
    ADD CONSTRAINT domain_permission_drafts_pkey PRIMARY KEY (id);


--
-- Name: domain_permission_excludes domain_permission_excludes_domain_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_permission_excludes
    ADD CONSTRAINT domain_permission_excludes_domain_key UNIQUE (domain);


--
-- Name: domain_permission_excludes domain_permission_excludes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_permission_excludes
    ADD CONSTRAINT domain_permission_excludes_pkey PRIMARY KEY (id);


--
-- Name: domain_permission_subscriptions domain_permission_subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_permission_subscriptions
    ADD CONSTRAINT domain_permission_subscriptions_pkey PRIMARY KEY (id);


--
-- Name: domain_permission_subscriptions domain_permission_subscriptions_title_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_permission_subscriptions
    ADD CONSTRAINT domain_permission_subscriptions_title_key UNIQUE (title);


--
-- Name: domain_permission_subscriptions domain_permission_subscriptions_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domain_permission_subscriptions
    ADD CONSTRAINT domain_permission_subscriptions_uri_key UNIQUE (uri);


--
-- Name: emojis domainshortcode; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.emojis
    ADD CONSTRAINT domainshortcode UNIQUE (shortcode, domain);


--
-- Name: email_domain_blocks email_domain_blocks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_domain_blocks
    ADD CONSTRAINT email_domain_blocks_pkey PRIMARY KEY (id);


--
-- Name: emoji_categories emoji_categories_name_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.emoji_categories
    ADD CONSTRAINT emoji_categories_name_key UNIQUE (name);


--
-- Name: emoji_categories emoji_categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.emoji_categories
    ADD CONSTRAINT emoji_categories_pkey PRIMARY KEY (id);


--
-- Name: emojis emojis_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.emojis
    ADD CONSTRAINT emojis_pkey UNIQUE (id);


--
-- Name: emojis emojis_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.emojis
    ADD CONSTRAINT emojis_uri_key UNIQUE (uri);


--
-- Name: federation_errors federation_errors_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.federation_errors
    ADD CONSTRAINT federation_errors_pkey PRIMARY KEY (id);


--
-- Name: filter_keywords filter_keywords_filter_id_keyword_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.filter_keywords
    ADD CONSTRAINT filter_keywords_filter_id_keyword_uniq UNIQUE (filter_id, keyword);


--
-- Name: filter_keywords filter_keywords_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.filter_keywords
    ADD CONSTRAINT filter_keywords_pkey PRIMARY KEY (id);


--
-- Name: filter_statuses filter_statuses_filter_id_status_id_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.filter_statuses
    ADD CONSTRAINT filter_statuses_filter_id_status_id_uniq UNIQUE (filter_id, status_id);


--
-- Name: filter_statuses filter_statuses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.filter_statuses
    ADD CONSTRAINT filter_statuses_pkey PRIMARY KEY (id);


--
-- Name: filters filters_account_id_title_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.filters
    ADD CONSTRAINT filters_account_id_title_uniq UNIQUE (account_id, title);


--
-- Name: filters filters_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.filters
    ADD CONSTRAINT filters_pkey PRIMARY KEY (id);


--
-- Name: follow_requests follow_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.follow_requests
    ADD CONSTRAINT follow_requests_pkey PRIMARY KEY (id);


--
-- Name: follow_requests follow_requests_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.follow_requests
    ADD CONSTRAINT follow_requests_uri_key UNIQUE (uri);


--
-- Name: followed_tags followed_tags_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.followed_tags
    ADD CONSTRAINT followed_tags_pkey PRIMARY KEY (account_id, tag_id);


--
-- Name: follows follows_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.follows
    ADD CONSTRAINT follows_pkey PRIMARY KEY (id);


--
-- Name: follows follows_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.follows
    ADD CONSTRAINT follows_uri_key UNIQUE (uri);


--
-- Name: follow_requests frsrctarget; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.follow_requests
    ADD CONSTRAINT frsrctarget UNIQUE (account_id, target_account_id);


--
-- Name: header_filter_allows header_filter_allows_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.header_filter_allows
    ADD CONSTRAINT header_filter_allows_pkey PRIMARY KEY (id);


--
-- Name: header_filter_blocks header_filter_blocks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.header_filter_blocks
    ADD CONSTRAINT header_filter_blocks_pkey PRIMARY KEY (id);


--
-- Name: poll_votes in_poll_by_account; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.poll_votes
    ADD CONSTRAINT in_poll_by_account UNIQUE (account_id, poll_id);


--
-- Name: instance_settings instance_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.instance_settings
    ADD CONSTRAINT instance_settings_pkey PRIMARY KEY (id);


--
-- Name: instances instances_domain_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.instances
    ADD CONSTRAINT instances_domain_key UNIQUE (domain);


--
-- Name: instances instances_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.instances
    ADD CONSTRAINT instances_pkey UNIQUE (id);


--
-- Name: interaction_requests interaction_requests_authorization_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.interaction_requests
    ADD CONSTRAINT interaction_requests_authorization_uri_key UNIQUE (authorization_uri);


--
-- Name: interaction_requests interaction_requests_interaction_request_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.interaction_requests
    ADD CONSTRAINT interaction_requests_interaction_request_uri_key UNIQUE (interaction_request_uri);


--
-- Name: interaction_requests interaction_requests_interaction_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.interaction_requests
    ADD CONSTRAINT interaction_requests_interaction_uri_key UNIQUE (interaction_uri);


--
-- Name: interaction_requests interaction_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.interaction_requests
    ADD CONSTRAINT interaction_requests_pkey PRIMARY KEY (id);


--
-- Name: interaction_requests interaction_requests_response_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.interaction_requests
    ADD CONSTRAINT interaction_requests_response_uri_key UNIQUE (response_uri);


--
-- Name: list_entries list_entries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.list_entries
    ADD CONSTRAINT list_entries_pkey PRIMARY KEY (id);


--
-- Name: lists listaccounttitle; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lists
    ADD CONSTRAINT listaccounttitle UNIQUE (title, account_id);


--
-- Name: list_entries listentrylistfollow; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.list_entries
    ADD CONSTRAINT listentrylistfollow UNIQUE (list_id, follow_id);


--
-- Name: lists lists_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lists
    ADD CONSTRAINT lists_pkey PRIMARY KEY (id);


--
-- Name: markers markers_account_id_timeline_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.markers
    ADD CONSTRAINT markers_account_id_timeline_uniq PRIMARY KEY (account_id, name);


--
-- Name: mentions mentions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mentions
    ADD CONSTRAINT mentions_pkey PRIMARY KEY (id);


--
-- Name: moves moveorigintarget; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.moves
    ADD CONSTRAINT moveorigintarget UNIQUE (origin_uri, target_uri);


--
-- Name: moves moves_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.moves
    ADD CONSTRAINT moves_pkey PRIMARY KEY (id);


--
-- Name: moves moves_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.moves
    ADD CONSTRAINT moves_uri_key UNIQUE (uri);


--
-- Name: media_attachments new_media_attachments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.media_attachments
    ADD CONSTRAINT new_media_attachments_pkey PRIMARY KEY (id);


--
-- Name: notifications notifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT notifications_pkey PRIMARY KEY (id);


--
-- Name: poll_votes poll_votes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.poll_votes
    ADD CONSTRAINT poll_votes_pkey PRIMARY KEY (id);


--
-- Name: polls polls_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.polls
    ADD CONSTRAINT polls_pkey PRIMARY KEY (id);


--
-- Name: polls polls_status_id_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.polls
    ADD CONSTRAINT polls_status_id_key UNIQUE (status_id);


--
-- Name: relay_matchers relay_matchers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.relay_matchers
    ADD CONSTRAINT relay_matchers_pkey PRIMARY KEY (id);


--
-- Name: relay_matchers relay_matchers_relay_id_keyword_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.relay_matchers
    ADD CONSTRAINT relay_matchers_relay_id_keyword_uniq UNIQUE (relay_id, keyword);


--
-- Name: relay_pushes relay_pushes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.relay_pushes
    ADD CONSTRAINT relay_pushes_pkey PRIMARY KEY (id);


--
-- Name: relay_subscriptions relay_subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.relay_subscriptions
    ADD CONSTRAINT relay_subscriptions_pkey PRIMARY KEY (id);


--
-- Name: reports reports_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reports
    ADD CONSTRAINT reports_pkey PRIMARY KEY (id);


--
-- Name: reports reports_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reports
    ADD CONSTRAINT reports_uri_key UNIQUE (uri);


--
-- Name: router_sessions router_sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.router_sessions
    ADD CONSTRAINT router_sessions_pkey PRIMARY KEY (id);


--
-- Name: rules rules_order_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rules
    ADD CONSTRAINT rules_order_key UNIQUE ("order");


--
-- Name: rules rules_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rules
    ADD CONSTRAINT rules_pkey PRIMARY KEY (id);


--
-- Name: scheduled_statuses scheduled_statuses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.scheduled_statuses
    ADD CONSTRAINT scheduled_statuses_pkey PRIMARY KEY (id);


--
-- Name: sin_bin_statuses sin_bin_statuses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sin_bin_statuses
    ADD CONSTRAINT sin_bin_statuses_pkey PRIMARY KEY (id);


--
-- Name: sin_bin_statuses sin_bin_statuses_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sin_bin_statuses
    ADD CONSTRAINT sin_bin_statuses_uri_key UNIQUE (uri);


--
-- Name: follows srctarget; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.follows
    ADD CONSTRAINT srctarget UNIQUE (account_id, target_account_id);


--
-- Name: status_bookmarks status_bookmarks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.status_bookmarks
    ADD CONSTRAINT status_bookmarks_pkey PRIMARY KEY (id);


--
-- Name: status_edits status_edits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.status_edits
    ADD CONSTRAINT status_edits_pkey PRIMARY KEY (id);


--
-- Name: status_faves status_faves_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.status_faves
    ADD CONSTRAINT status_faves_pkey UNIQUE (id);


--
-- Name: status_faves status_faves_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.status_faves
    ADD CONSTRAINT status_faves_uri_key UNIQUE (uri);


--
-- Name: status_pins status_pins_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.status_pins
    ADD CONSTRAINT status_pins_pkey PRIMARY KEY (status_id);


--
-- Name: status_to_emojis statusemoji; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.status_to_emojis
    ADD CONSTRAINT statusemoji UNIQUE (status_id, emoji_id);


--
-- Name: statuses statuses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.statuses
    ADD CONSTRAINT statuses_pkey PRIMARY KEY (id);


--
-- Name: statuses statuses_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.statuses
    ADD CONSTRAINT statuses_uri_key UNIQUE (uri);


--
-- Name: status_faves statusfaveaccountstatus; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.status_faves
    ADD CONSTRAINT statusfaveaccountstatus UNIQUE (account_id, status_id);


--
-- Name: status_to_tags statustag; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.status_to_tags
    ADD CONSTRAINT statustag UNIQUE (status_id, tag_id);


--
-- Name: tags tags_name_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tags
    ADD CONSTRAINT tags_name_key UNIQUE (name);


--
-- Name: tags tags_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tags
    ADD CONSTRAINT tags_pkey PRIMARY KEY (id);


--
-- Name: thread_mutes thread_mute_thread_id_account_id; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.thread_mutes
    ADD CONSTRAINT thread_mute_thread_id_account_id UNIQUE (thread_id, account_id);


--
-- Name: thread_mutes thread_mutes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.thread_mutes
    ADD CONSTRAINT thread_mutes_pkey PRIMARY KEY (id);


--
-- Name: threads threads_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.threads
    ADD CONSTRAINT threads_pkey PRIMARY KEY (id);


--
-- Name: tokens tokens_id_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tokens
    ADD CONSTRAINT tokens_id_key UNIQUE (id);


--
-- Name: tokens tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tokens
    ADD CONSTRAINT tokens_pkey PRIMARY KEY (id, code, access, refresh);


--
-- Name: tombstones tombstones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tombstones
    ADD CONSTRAINT tombstones_pkey PRIMARY KEY (id);


--
-- Name: tombstones tombstones_uri_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tombstones
    ADD CONSTRAINT tombstones_uri_key UNIQUE (uri);


--
-- Name: user_mutes user_mutes_account_id_target_account_id_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_mutes
    ADD CONSTRAINT user_mutes_account_id_target_account_id_uniq UNIQUE (account_id, target_account_id);


--
-- Name: user_mutes user_mutes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_mutes
    ADD CONSTRAINT user_mutes_pkey PRIMARY KEY (id);


--
-- Name: users users_account_id_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_account_id_key UNIQUE (account_id);


--
-- Name: users users_email_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_key UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: vapid_key_pairs vapid_key_pairs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vapid_key_pairs
    ADD CONSTRAINT vapid_key_pairs_pkey PRIMARY KEY (id);


--
-- Name: web_push_subscriptions web_push_subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.web_push_subscriptions
    ADD CONSTRAINT web_push_subscriptions_pkey PRIMARY KEY (id);


--
-- Name: web_push_subscriptions web_push_subscriptions_token_id_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.web_push_subscriptions
    ADD CONSTRAINT web_push_subscriptions_token_id_key UNIQUE (token_id);


--
-- Name: worker_tasks worker_tasks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.worker_tasks
    ADD CONSTRAINT worker_tasks_pkey PRIMARY KEY (id);


--
-- Name: account_stats_last_status_at_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX account_stats_last_status_at_idx ON public.account_stats USING btree (last_status_at DESC) WHERE (last_status_at IS NOT NULL);


--
-- Name: accounts_directory_local_only_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX accounts_directory_local_only_idx ON public.accounts USING btree (domain, discoverable, suspended_at, created_at DESC) WHERE ((domain IS NULL) AND (discoverable = true) AND (suspended_at IS NULL));


--
-- Name: accounts_domain_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX accounts_domain_idx ON public.accounts USING btree (domain);


--
-- Name: accounts_followers_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX accounts_followers_uri_idx ON public.accounts USING btree (followers_uri);


--
-- Name: accounts_following_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX accounts_following_uri_idx ON public.accounts USING btree (following_uri);


--
-- Name: accounts_inbox_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX accounts_inbox_uri_idx ON public.accounts USING btree (inbox_uri);


--
-- Name: accounts_outbox_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX accounts_outbox_uri_idx ON public.accounts USING btree (outbox_uri);


--
-- Name: accounts_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX accounts_uri_idx ON public.accounts USING btree (uri);


--
-- Name: accounts_url_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX accounts_url_idx ON public.accounts USING btree (url);


--
-- Name: admin_actions_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_actions_account_id_idx ON public.admin_actions USING btree (account_id);


--
-- Name: admin_actions_target_category_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_actions_target_category_idx ON public.admin_actions USING btree (target_category);


--
-- Name: admin_actions_target_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_actions_target_id_idx ON public.admin_actions USING btree (target_id);


--
-- Name: admin_actions_type_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_actions_type_idx ON public.admin_actions USING btree (type);


--
-- Name: applications_client_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX applications_client_id_idx ON public.applications USING btree (client_id);


--
-- Name: applications_managed_by_user_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX applications_managed_by_user_id_idx ON public.applications USING btree (managed_by_user_id);


--
-- Name: conversations_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX conversations_account_id_idx ON public.conversations USING btree (account_id);


--
-- Name: conversations_last_status_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX conversations_last_status_id_idx ON public.conversations USING btree (last_status_id);


--
-- Name: domain_allows_domain_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX domain_allows_domain_idx ON public.domain_allows USING btree (domain);


--
-- Name: domain_blocks_domain_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX domain_blocks_domain_idx ON public.domain_blocks USING btree (domain);


--
-- Name: domain_permission_drafts_domain_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX domain_permission_drafts_domain_idx ON public.domain_permission_drafts USING btree (domain);


--
-- Name: domain_permission_drafts_subscription_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX domain_permission_drafts_subscription_id_idx ON public.domain_permission_drafts USING btree (subscription_id);


--
-- Name: domain_permission_subscriptions_permission_type_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX domain_permission_subscriptions_permission_type_idx ON public.domain_permission_subscriptions USING btree (permission_type);


--
-- Name: domain_permission_subscriptions_priority_order_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX domain_permission_subscriptions_priority_order_idx ON public.domain_permission_subscriptions USING btree (priority DESC);


--
-- Name: emojis_available_custom_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX emojis_available_custom_idx ON public.emojis USING btree (visible_in_picker, disabled, shortcode);


--
-- Name: emojis_image_static_url_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX emojis_image_static_url_idx ON public.emojis USING btree (image_static_url);


--
-- Name: federation_errors_instance_id_type_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX federation_errors_instance_id_type_idx ON public.federation_errors USING btree (instance_id, type, id DESC);


--
-- Name: filter_keywords_filter_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX filter_keywords_filter_id_idx ON public.filter_keywords USING btree (filter_id);


--
-- Name: filter_statuses_filter_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX filter_statuses_filter_id_idx ON public.filter_statuses USING btree (filter_id);


--
-- Name: filters_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX filters_account_id_idx ON public.filters USING btree (account_id);


--
-- Name: follow_requests_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX follow_requests_account_id_idx ON public.follow_requests USING btree (account_id, updated_at DESC);


--
-- Name: follow_requests_target_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX follow_requests_target_account_id_idx ON public.follow_requests USING btree (target_account_id, updated_at DESC);


--
-- Name: follows_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX follows_account_id_idx ON public.follows USING btree (account_id, updated_at DESC);


--
-- Name: follows_target_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX follows_target_account_id_idx ON public.follows USING btree (target_account_id, updated_at DESC);


--
-- Name: interaction_requests_accepted_at_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX interaction_requests_accepted_at_idx ON public.interaction_requests USING btree (accepted_at);


--
-- Name: interaction_requests_interacting_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX interaction_requests_interacting_account_id_idx ON public.interaction_requests USING btree (interacting_account_id);


--
-- Name: interaction_requests_rejected_at_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX interaction_requests_rejected_at_idx ON public.interaction_requests USING btree (rejected_at);


--
-- Name: interaction_requests_target_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX interaction_requests_target_account_id_idx ON public.interaction_requests USING btree (target_account_id);


--
-- Name: interaction_requests_target_status_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX interaction_requests_target_status_id_idx ON public.interaction_requests USING btree (target_status_id);


--
-- Name: list_entries_follow_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX list_entries_follow_id_idx ON public.list_entries USING btree (follow_id);


--
-- Name: list_entries_list_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX list_entries_list_id_idx ON public.list_entries USING btree (list_id);


--
-- Name: lists_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lists_account_id_idx ON public.lists USING btree (account_id);


--
-- Name: media_attachments_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX media_attachments_account_id_idx ON public.media_attachments USING btree (account_id);


--
-- Name: media_attachments_cleanup_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX media_attachments_cleanup_idx ON public.media_attachments USING btree (file_path, thumbnail_path);


--
-- Name: media_attachments_status_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX media_attachments_status_id_idx ON public.media_attachments USING btree (status_id);


--
-- Name: mentions_status_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX mentions_status_id_idx ON public.mentions USING btree (status_id);


--
-- Name: notifications_target_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notifications_target_account_id_idx ON public.notifications USING btree (target_account_id);


--
-- Name: relay_pushes_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relay_pushes_account_id_idx ON public.relay_pushes USING btree (account_id);


--
-- Name: relay_pushes_relay_actor_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relay_pushes_relay_actor_uri_idx ON public.relay_pushes USING btree (relay_actor_uri);


--
-- Name: relay_subscriptions_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relay_subscriptions_account_id_idx ON public.relay_subscriptions USING btree (account_id);


--
-- Name: relay_subscriptions_relay_actor_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relay_subscriptions_relay_actor_uri_idx ON public.relay_subscriptions USING btree (relay_actor_uri);


--
-- Name: report_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX report_account_id_idx ON public.reports USING btree (account_id);


--
-- Name: report_target_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX report_target_account_id_idx ON public.reports USING btree (target_account_id);


--
-- Name: scheduled_statuses_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX scheduled_statuses_account_id_idx ON public.scheduled_statuses USING btree (account_id);


--
-- Name: scheduled_statuses_scheduled_at_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX scheduled_statuses_scheduled_at_idx ON public.scheduled_statuses USING btree (scheduled_at);


--
-- Name: sin_bin_statuses_account_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sin_bin_statuses_account_uri_idx ON public.sin_bin_statuses USING btree (account_uri);


--
-- Name: sin_bin_statuses_domain_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sin_bin_statuses_domain_idx ON public.sin_bin_statuses USING btree (domain);


--
-- Name: sin_bin_statuses_in_reply_to_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sin_bin_statuses_in_reply_to_uri_idx ON public.sin_bin_statuses USING btree (in_reply_to_uri);


--
-- Name: status_faves_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX status_faves_account_id_idx ON public.status_faves USING btree (account_id);


--
-- Name: status_faves_pending_approval_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX status_faves_pending_approval_idx ON public.status_faves USING btree (pending_approval);


--
-- Name: status_faves_status_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX status_faves_status_id_idx ON public.status_faves USING btree (status_id);


--
-- Name: status_to_tags_status_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX status_to_tags_status_id_idx ON public.status_to_tags USING btree (status_id);


--
-- Name: status_to_tags_tag_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX status_to_tags_tag_id_idx ON public.status_to_tags USING btree (tag_id);


--
-- Name: status_to_tags_tag_timeline_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX status_to_tags_tag_timeline_idx ON public.status_to_tags USING btree (tag_id, status_id);


--
-- Name: statuses_account_id_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_account_id_id_idx ON public.statuses USING btree (account_id, id DESC);


--
-- Name: statuses_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_account_id_idx ON public.statuses USING btree (account_id);


--
-- Name: statuses_account_id_pending_approval_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_account_id_pending_approval_idx ON public.statuses USING btree (account_id) WHERE (((flags)::integer & 32) <> 0);


--
-- Name: statuses_boost_of_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_boost_of_account_id_idx ON public.statuses USING btree (boost_of_account_id);


--
-- Name: statuses_boost_of_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_boost_of_id_idx ON public.statuses USING btree (boost_of_id);


--
-- Name: statuses_deleted_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_deleted_idx ON public.statuses USING btree (id DESC) WHERE (((flags)::integer & 2) <> 0);


--
-- Name: statuses_home_timeline_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_home_timeline_idx ON public.statuses USING btree (account_id, id DESC) WHERE ((((flags)::integer & 32) = 0) AND (((flags)::integer & 2) = 0));


--
-- Name: statuses_in_reply_to_account_id_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_in_reply_to_account_id_id_idx ON public.statuses USING btree (in_reply_to_account_id, id DESC);


--
-- Name: statuses_in_reply_to_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_in_reply_to_id_idx ON public.statuses USING btree (in_reply_to_id);


--
-- Name: statuses_in_reply_to_uri_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_in_reply_to_uri_idx ON public.statuses USING btree (in_reply_to_uri);


--
-- Name: statuses_local_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_local_idx ON public.statuses USING btree (visibility, id DESC) WHERE ((((flags)::integer & 8) <> 0) AND (((flags)::integer & 32) = 0) AND (((flags)::integer & 2) = 0));


--
-- Name: statuses_local_threads_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_local_threads_idx ON public.statuses USING btree (thread_id) WHERE (((flags)::integer & 8) <> 0);


--
-- Name: statuses_local_timeline_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_local_timeline_idx ON public.statuses USING btree (visibility, id DESC) WHERE ((boost_of_id IS NULL) AND (visibility = 2) AND (((flags)::integer & 8) <> 0) AND (((flags)::integer & 32) = 0) AND (((flags)::integer & 2) = 0));


--
-- Name: statuses_poll_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_poll_id_idx ON public.statuses USING btree (poll_id);


--
-- Name: statuses_polls_scheduler_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_polls_scheduler_index ON public.statuses USING btree (poll_id) WHERE ((((flags)::integer & 8) <> 0) AND (((flags)::integer & 2) = 0));


--
-- Name: statuses_profile_web_view_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_profile_web_view_idx ON public.statuses USING btree (account_id, visibility, id DESC) WHERE ((in_reply_to_uri IS NULL) AND (boost_of_id IS NULL) AND ((visibility = 2) OR (visibility = 3)) AND (((flags)::integer & 8) <> 0) AND (((flags)::integer & 16) <> 0) AND (((flags)::integer & 2) = 0));


--
-- Name: statuses_profile_web_view_including_boosts_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_profile_web_view_including_boosts_idx ON public.statuses USING btree (account_id, visibility, id DESC) WHERE ((in_reply_to_uri IS NULL) AND ((visibility = 2) OR (visibility = 3)) AND (((flags)::integer & 8) <> 0) AND (((flags)::integer & 16) <> 0) AND (((flags)::integer & 2) = 0));


--
-- Name: statuses_public_timeline_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_public_timeline_idx ON public.statuses USING btree (id DESC) WHERE ((visibility = 2) AND (boost_of_id IS NULL) AND (((flags)::integer & 32) = 0) AND (((flags)::integer & 2) = 0));


--
-- Name: statuses_thread_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_thread_id_idx ON public.statuses USING btree (thread_id);


--
-- Name: statuses_url_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_url_idx ON public.statuses USING btree (url);


--
-- Name: statuses_visibility_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX statuses_visibility_idx ON public.statuses USING btree (visibility);


--
-- Name: tokens_access_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tokens_access_idx ON public.tokens USING btree (access);


--
-- Name: tokens_client_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tokens_client_id_idx ON public.tokens USING btree (client_id);


--
-- Name: tokens_last_used_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tokens_last_used_idx ON public.tokens USING btree (last_used DESC);


--
-- Name: user_mutes_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX user_mutes_account_id_idx ON public.user_mutes USING btree (account_id);


--
-- Name: users_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_account_id_idx ON public.users USING btree (account_id);


--
-- Name: web_push_subscriptions_account_id_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX web_push_subscriptions_account_id_idx ON public.web_push_subscriptions USING btree (account_id);


--
-- PostgreSQL database dump complete
--

