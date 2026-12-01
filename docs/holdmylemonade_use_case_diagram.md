```mermaid
flowchart LR
    guest["Svečias"]
    parent["Tėvas"]
    kid["Vaikas"]

    subgraph system["Hold My Lemonade sistema"]
        uc1(("Peržiūrėti viešą turinį"))
        uc2(("Pradėti demo režimą"))
        uc3(("Prisijungti / registruotis"))
        uc4(("Užbaigti onboarding"))
        uc5(("Pridėti vaiką"))
        uc6(("Sukurti tikslą"))
        uc7(("Patvirtinti tikslą"))
        uc8(("Sukurti apdovanojimą"))
        uc9(("Patvirtinti išpirkimą"))
        uc10(("Patvirtinti vaiko apdovanojimo pasiūlymą"))
        uc11(("Peržiūrėti dashboard ir insights"))
        uc12(("Tvarkyti passkeys ir nustatymus"))
        uc13(("Prisijungti username/slaptažodžiu"))
        uc14(("Sukurti tikslą pasiūlymui"))
        uc15(("Pažymėti tikslą kaip atliktą"))
        uc16(("Išpirkti apdovanojimą"))
        uc17(("Pasiūlyti apdovanojimą"))
        uc18(("Peržiūrėti streak ir badge informaciją"))
    end

    guest --> uc1
    guest --> uc2
    guest --> uc3

    parent --> uc4
    parent --> uc5
    parent --> uc6
    parent --> uc7
    parent --> uc8
    parent --> uc9
    parent --> uc10
    parent --> uc11
    parent --> uc12

    kid --> uc13
    kid --> uc14
    kid --> uc15
    kid --> uc16
    kid --> uc17
    kid --> uc18
```
