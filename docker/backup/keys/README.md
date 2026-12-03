# AfroLandTech export public key (Prompt 13, D13-1)

The backup agent encrypts every tenant export download to the RSA public key in `export-public-key.pem` here
(at least 3072 bits). Only the PUBLIC key is ever placed on a server; the private key stays with AfroLandTech
offline (see `docs/runbooks/offboard-a-school.md`). Everything in this folder except this README is git-ignored.
`tests/backup/run.sh` writes a throwaway test key pair here and removes it afterwards.
