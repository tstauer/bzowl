#include "core/uuid.h"

#include <random>

namespace league
{
std::string newUuid()
{
    static const char digits[] = "0123456789abcdef";
    static std::random_device random;
    std::uniform_int_distribution<int> anyDigit(0, 15);

    // https://www.rfc-editor.org/rfc/rfc9562#section-5.4
    std::string id = "xxxxxxxx-xxxx-4xxx-Nxxx-xxxxxxxxxxxx";
    for (char &character : id)
    {
        if (character == 'x')
            character = digits[anyDigit(random)];
        else if (character == 'N')
            character = digits[8 + anyDigit(random) % 4];
    }

    return id;
}
}
