"""PW-01, from the database side: how many enrolments one learner has for one course.

    python3 count.py

The API created the second row; this shows both of them and what the learner sees.
"""
import os
import subprocess

DB = os.environ.get("PENTEST_DB", "vakproef-pentest-mariadb-1")
LEARNER = "00000000-0000-4000-8000-0000000b0001"
COURSE = "00000000-0000-4000-8000-00000000c001"

QUERY = (
    "select id, learner_id, course_id, status from enrollments "
    f"where learner_id='{LEARNER}' and course_id='{COURSE}';"
)


def main() -> None:
    result = subprocess.run(
        ["docker", "exec", DB, "mariadb", "-uvakproef", "-pvakproef", "vakproef", "-e", QUERY],
        capture_output=True,
        text=True,
        check=True,
    )
    rows = [line for line in result.stdout.splitlines() if line.strip()][1:]
    print(result.stdout.strip())
    print(f"\n{len(rows)} enrolment(s) for one learner and one course")
    print("a unique index would have made the second insert fail:")
    print("  alter table enrollments add unique enrollments_learner_course_unique (learner_id, course_id);")


if __name__ == "__main__":
    main()
