# The core of the plugin and its tests, without the game. C++11, like the game server itself.
SOURCES := $(wildcard leagueMatches/core/*.cpp tests/*.cpp)
OBJECTS := $(SOURCES:%.cpp=build/%.o)
CXXFLAGS := -std=c++11 -O1 -g -Wall -Wextra -Werror -pedantic -fsanitize=undefined -fsanitize-undefined-trap-on-error -MMD
CPPFLAGS := -isystem leagueMatches/third_party -IleagueMatches -Itests -isystem .

build/plugin-tests: $(OBJECTS)
	$(CXX) $(CXXFLAGS) -o $@ $^

build/%.o: %.cpp
	@mkdir -p $(@D)
	$(CXX) $(CPPFLAGS) $(CXXFLAGS) -c -o $@ $<

-include $(OBJECTS:.o=.d)
