# v4 contract audit

Compared master 1e33a79 with Laravel ff3e602 and storage b3466e9. The old
positional checker reported the same 178 differences in the migration and
the P10 rehearsal. The list below preserves each original diagnostic.

| Original group | Count | Disposition and evidence |
| --- | ---: | --- |
| Reordered allOf | 117 | 46 references, 46 types, 21 data keys and two pairs of type/start_year. Equivalent after composition, including user favorites and paginated lists. |
| Anime response enums | 6 | Two sets of type/enum/allOf. Corrected anime and anime_full to include CM, PV and TV Special from anime_types. These are existing labels. V4ContractTest verifies schema and HTTP results. |
| Anime query enum | 3 | Preserved display labels and lowercase keys. Search and top anime normalize TV Special to tv_special before validation. V4ContractTest exercises both endpoints. |
| Recent reviews | 2 | Additive documentation. Previously empty response schemas now describe pagination and data. |
| Nullable fields | 50 | Wider documented domains. See Rc1NullSafetyTest, Rc2NullTotalsTest and the parser migration notes in UPGRADING.md. Treat nullable values as a consumer compatibility risk. |

## Semantic comparison

Run script/openapi-compat OLD.json NEW.json. Exit 0 means compatible within
the supported GET surface, 1 reports differences, 2 means comparison failed.
Do not accept either nonzero status without review. Run the Python regression
tests with python3 tests/contract/test_openapi.py.

The corrected spec compared to P5 widens the previously incomplete anime
response enum at nine operations. Compare to the original master anime_types
to verify those values were already documented. Do not waive future enum drift.

Against master, resolving references exposes 149 nullable response locations
(including 102 URL occurrences). Both query enum differences are resolved. These counts
are operation occurrences and overlap the original diagnostics. The legacy
episode score float pseudo-type now uses number with format float and the same
1 to 5 bounds. Review clients that assume non-null fields or integral score
percentages before rollout. Keep parser value changes visible in release notes.

## Original diagnostics

Each nullable line maps to the nullable group. For anime.type, anime_full.type
and anime_search_query_type use the corresponding enum row. The two /reviews/
lines are recent reviews. All remaining lines are composition changes.

```text
anime_search_query_type changed type
anime_search_query_type changed enum
anime_search_query_type changed allOf
anime_episodes changed type
anime_episodes changed $ref
anime_episodes lost data
anime_episodes changed type
anime_episodes changed $ref
anime_videos_episodes changed type
anime_videos_episodes changed $ref
anime_videos_episodes lost data
anime_videos_episodes changed type
anime_videos_episodes changed $ref
schedules changed type
schedules changed $ref
schedules lost data
schedules changed type
schedules changed $ref
users_search changed type
users_search changed $ref
users_search lost data
users_search changed type
users_search changed $ref
user_friends changed type
user_friends changed $ref
user_friends lost data
user_friends changed type
user_friends changed $ref
user_clubs changed type
user_clubs changed $ref
user_clubs lost data
user_clubs changed type
user_clubs changed $ref
watch_episodes changed type
watch_episodes changed $ref
watch_episodes lost data
watch_episodes changed type
watch_episodes changed $ref
anime_search changed type
anime_search changed $ref
anime_search lost data
anime_search changed type
anime_search changed $ref
anime_full.type changed type
anime_full.type changed enum
anime_full.type changed allOf
anime.type changed type
anime.type changed enum
anime.type changed allOf
characters_search changed type
characters_search changed $ref
characters_search lost data
characters_search changed type
characters_search changed $ref
clubs_search changed type
clubs_search changed $ref
clubs_search lost data
clubs_search changed type
clubs_search changed $ref
mal_url.url changed nullable
mal_url_2.url changed nullable
entry_meta.image_url changed nullable
genre.mal_id changed nullable
magazines changed type
magazines changed $ref
magazines lost data
magazines changed type
magazines changed $ref
magazine.mal_id changed nullable
manga_search changed type
manga_search changed $ref
manga_search lost data
manga_search changed type
manga_search changed $ref
news.data[].mal_id changed nullable
news.data[].date changed nullable
people_search changed type
people_search changed $ref
people_search lost data
people_search changed type
people_search changed $ref
person_full.favorites changed nullable
person_full.voices[].role changed nullable
person.favorites changed nullable
person_voice_acting_roles.data[].role changed nullable
producers changed type
producers changed $ref
producers lost data
producers changed type
producers changed $ref
producer.mal_id changed nullable
user_favorites.anime[] changed type
user_favorites.anime[] changed $ref
user_favorites.anime[] lost type
user_favorites.anime[] lost start_year
user_favorites.anime[] changed type
user_favorites.anime[] changed $ref
user_favorites.manga[] changed type
user_favorites.manga[] changed $ref
user_favorites.manga[] lost type
user_favorites.manga[] lost start_year
user_favorites.manga[] changed type
user_favorites.manga[] changed $ref
user_profile_full.statistics.anime.days_watched changed nullable
user_profile_full.statistics.anime.mean_score changed nullable
user_profile_full.statistics.anime.total_entries changed nullable
user_profile_full.statistics.anime.rewatched changed nullable
user_profile_full.statistics.anime.episodes_watched changed nullable
user_profile_full.statistics.manga.days_read changed nullable
user_profile_full.statistics.manga.mean_score changed nullable
user_profile_full.statistics.manga.total_entries changed nullable
user_profile_full.statistics.manga.reread changed nullable
user_profile_full.statistics.manga.chapters_read changed nullable
user_profile_full.statistics.manga.volumes_read changed nullable
users_temp.data[].images.jpg.image_url changed nullable
users_temp.data[].images.webp.image_url changed nullable
users_temp.data[].last_online changed nullable
users_temp.data[].location changed nullable
users_temp.data[].anime_stats.days_watched changed nullable
users_temp.data[].anime_stats.mean_score changed nullable
users_temp.data[].anime_stats.total_entries changed nullable
users_temp.data[].anime_stats.rewatched changed nullable
users_temp.data[].anime_stats.episodes_watched changed nullable
users_temp.data[].manga_stats.days_read changed nullable
users_temp.data[].manga_stats.mean_score changed nullable
users_temp.data[].manga_stats.total_entries changed nullable
users_temp.data[].manga_stats.reread changed nullable
users_temp.data[].manga_stats.chapters_read changed nullable
users_temp.data[].manga_stats.volumes_read changed nullable
users_temp.data[].about changed nullable
user_statistics.data.anime.days_watched changed nullable
user_statistics.data.anime.mean_score changed nullable
user_statistics.data.anime.total_entries changed nullable
user_statistics.data.anime.rewatched changed nullable
user_statistics.data.anime.episodes_watched changed nullable
user_statistics.data.manga.days_read changed nullable
user_statistics.data.manga.mean_score changed nullable
user_statistics.data.manga.total_entries changed nullable
user_statistics.data.manga.reread changed nullable
user_statistics.data.manga.chapters_read changed nullable
user_statistics.data.manga.volumes_read changed nullable
recommendations changed type
recommendations changed $ref
recommendations lost data
recommendations changed type
recommendations changed $ref
anime_reviews changed type
anime_reviews changed $ref
anime_reviews lost data
anime_reviews changed type
anime_reviews changed $ref
manga_reviews changed type
manga_reviews changed $ref
manga_reviews lost data
manga_reviews changed type
manga_reviews changed $ref
anime_userupdates changed type
anime_userupdates changed $ref
anime_userupdates lost data
anime_userupdates changed type
anime_userupdates changed $ref
manga_userupdates changed type
manga_userupdates changed $ref
manga_userupdates lost data
manga_userupdates changed type
manga_userupdates changed $ref
/reviews/anime changed allOf
/reviews/manga changed allOf
/top/reviews.data changed type
/top/reviews.data changed $ref
/top/reviews.data lost data
/top/reviews.data changed type
/top/reviews.data changed $ref
/users/{username}/reviews.data changed type
/users/{username}/reviews.data changed $ref
/users/{username}/reviews.data lost data
/users/{username}/reviews.data changed type
/users/{username}/reviews.data changed $ref
```
