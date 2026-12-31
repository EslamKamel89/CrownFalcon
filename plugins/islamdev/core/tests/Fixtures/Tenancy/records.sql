-- Applied exclusively by the disposable cluster owner. Keep business markers distinct.
CREATE TABLE trial_actors (id integer PRIMARY KEY);
CREATE TABLE trial_editors (actor_id integer PRIMARY KEY REFERENCES trial_actors);
CREATE TABLE trial_choices (id integer PRIMARY KEY, label text NOT NULL);
CREATE TABLE trial_records (
    id integer PRIMARY KEY,
    title varchar(60) NOT NULL,
    amount numeric(18,4) NOT NULL,
    due date
);
CREATE TABLE trial_links (
    record_id integer PRIMARY KEY REFERENCES trial_records,
    choice_id integer NOT NULL REFERENCES trial_choices
);

INSERT INTO trial_actors VALUES (7), (8);
INSERT INTO trial_editors SELECT id FROM trial_actors WHERE :'editor'::boolean;
INSERT INTO trial_choices VALUES (1, :'marker' || ' North'), (2, :'marker' || ' South');
INSERT INTO trial_choices SELECT 999, 'B only' WHERE :'marker' = 'B';
INSERT INTO trial_records VALUES
    (42, :'marker' || ' Atlas', 90000000000000.1234, '2026-12-30'),
    (43, :'marker' || ' Beacon', 2.0000, NULL),
    (44, :'marker' || ' Cove', 5.2500, NULL);
INSERT INTO trial_links VALUES (42, 1), (43, 2), (44, 1);

GRANT SELECT, DELETE ON trial_editors TO :"role";
GRANT SELECT ON trial_actors, trial_choices TO :"role";
GRANT SELECT, INSERT, UPDATE, DELETE ON trial_records, trial_links TO :"role";
