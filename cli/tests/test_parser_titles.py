from imladris.cli.parsers.titles import basename, clip_title


def test_short_titles_are_kept_and_whitespace_collapsed() -> None:
    assert clip_title("a\n  b") == "a b"


def test_long_titles_are_cut_on_a_word_boundary_within_the_limit() -> None:
    out = clip_title("word " * 100)
    assert len(out) <= 200
    assert out.endswith("word…")


def test_an_unbroken_run_is_cut_hard() -> None:
    assert len(clip_title("x" * 500)) == 200


def test_leaf_handles_both_separators() -> None:
    assert basename("C:\\a\\b.exe") == "b.exe"
    assert basename("/usr/bin/ls") == "ls"
