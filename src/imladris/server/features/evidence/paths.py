from typing import Annotated

from fastapi import Path

EvidencePath = Annotated[str, Path(pattern=r"^EV-\d+$")]
