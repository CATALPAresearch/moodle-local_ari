# Learner Model API Documentation

## Endpoint

`GET /local/ari/api/learner_model.php`

Example: http://localhost/moodle/local/ari/lm/index.php?user_id=2&course_id=2&period=SS25
It requests data for the Moodle admin (user_id=2) realted to the first created course (course_id=2) for the summer semester 2025 (SS25).

## HTTP GET Parameters

| Parameter | Type    | Required | Description                                 | Example                              |
| --------- | ------- | -------- | ------------------------------------------- | ------------------------------------ |
| user_id   | integer | Yes      | Moodle user ID                              | 1019                                 |
| course_id | integer | Yes      | Moodle course ID                            | 2                                    |
| period    | string  | No       | Time period filter. Default: ""             | WS22, SS23, or 2021-04-01:2021-09-30 |
| format    | string  | No       | Output format (json or html). Default: json | json                                 |

## Basic Response Format (JSON)

```json
{
  "api": {
    "path": "string",
    "execution_time_utc": 1234567890,
    "execution_duration": 0.523
  },
  "user": {
    "user_id": 1019,
    "course_id": 2,
    "semester": "SS22"
  },
  "course": {
    "first_access": 1234567890,
    "last_access": 1234567890,
    "number_of_sessions": 42
  }
}
```

## Specific Response Formats for Activities (JSON)

```json
{ "tba": "soon" }
```
